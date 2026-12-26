<?php

namespace Kanboard\Plugin\Veil\Model;

use Kanboard\Core\Base;
use Kanboard\Core\Security\Role;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\ProjectUserRoleModel;
use Kanboard\Plugin\Veil\Core\Masker;

/**
 * One user's privacy settings, stored in user_metadata (spec § Settings). Every value fits the 255-character
 * VARCHAR that MariaDB and Postgres give the metadata column. Invalid stored values read as defaults.
 */
class VeilSettings extends Base
{
    public const CATEGORIES = ['people', 'projects', 'contact', 'money', 'words', 'descriptions', 'titles'];
    public const DEFAULT_CATEGORIES = ['people', 'projects', 'contact', 'words'];
    public const MAX_WORDS = 20;
    public const WORD_MIN = 3;
    public const WORD_MAX = 64;
    public const VALUE_MAX = 255;

    /** Grows with every save; not a setting, so get() and the API leave it out. */
    private const REVISION = 'veil_revision';

    private const KEYS = [
        'enabled' => 'veil_enabled',
        'style' => 'veil_style',
        'categories' => 'veil_categories',
        'words' => 'veil_words',
        'hidden' => 'veil_hidden',
        'avatars' => 'veil_avatars',
    ];

    /** @return array{enabled: bool, style: string, categories: list<string>, words: list<string>, hidden: list<int>, avatars: bool} */
    public function get(int $userId): array
    {
        return $this->snapshot($userId)[0];
    }

    /** @return array{0: array, 1: int} the settings and their revision from one read, so they always belong together */
    public function snapshot(int $userId): array
    {
        $raw = $userId > 0 ? $this->userMetadataModel->getAll($userId) : [];
        $read = fn (string $field) => $raw[self::KEYS[$field]] ?? null;

        $categories = $read('categories');
        $words = is_string($read('words')) ? json_decode($read('words'), true) : null;

        $settings = [
            'enabled' => $read('enabled') === '1',
            'style' => in_array($read('style'), Masker::STYLES, true) ? $read('style') : Masker::DEFAULT_STYLE,
            'categories' => is_string($categories)
                ? array_values(array_intersect(self::splitList($categories), self::CATEGORIES))
                : self::DEFAULT_CATEGORIES,
            'words' => is_array($words) && self::wordsError($words) === null ? array_values($words) : [],
            'hidden' => is_string($read('hidden')) ? self::ids($read('hidden')) : [],
            'avatars' => $read('avatars') !== '0',
        ];

        return [$settings, (int) ($raw[self::REVISION] ?? 0)];
    }

    /** Microseconds, or one more than the last revision if the clock was set back. */
    private function nextRevision(int $userId): string
    {
        return (string) max($this->snapshot($userId)[1] + 1, (int) (microtime(true) * 1_000_000));
    }

    /**
     * Run $write while holding the user's revision row, so saves happen one after another and the last one to commit
     * has the highest revision. The first statement is an UPDATE: it takes the lock on every database Kanboard supports.
     */
    private function locked(int $userId, \Closure $write): mixed
    {
        $row = ['user_id' => $userId, 'name' => self::REVISION];
        if (!$this->userMetadataModel->exists($userId, self::REVISION)) {
            try {
                $this->db->table('user_has_metadata')->insert($row + ['value' => '0']);
            } catch (\Throwable) {
                // Another request just added it.
            }
        }
        $this->db->startTransaction();
        try {
            $this->db->table('user_has_metadata')->eq('user_id', $userId)->eq('name', self::REVISION)->update(['changed_on' => time()]);
            $result = $write();
            $this->db->closeTransaction();
        } catch (\Throwable $error) {
            $this->db->cancelTransaction();
            throw $error;
        }

        return $result;
    }

    /**
     * Validate $input over the user's current settings and write every key, or write nothing.
     *
     * @return array<string, string> field => error message; empty on success
     */
    public function save(int $userId, array $input): array
    {
        $errors = $this->validate($userId, $input)[1];

        // Validated again under the lock, so a field left out keeps what another tab has just saved.
        return $errors !== [] ? $errors : $this->locked($userId, fn (): array => $this->write($userId, $input));
    }

    /** @return array<string, string> */
    private function write(int $userId, array $input): array
    {
        [$values, $errors] = $this->validate($userId, $input);
        if ($errors !== []) {
            return $errors;
        }

        $this->userMetadataModel->save($userId, [
            self::KEYS['enabled'] => $values['enabled'] ? '1' : '0',
            self::KEYS['style'] => $values['style'],
            self::KEYS['categories'] => implode(',', $values['categories']),
            self::KEYS['words'] => self::encodeWords($values['words']),
            self::KEYS['hidden'] => implode(',', $values['hidden']),
            self::KEYS['avatars'] => $values['avatars'] ? '1' : '0',
            self::REVISION => $this->nextRevision($userId),
        ]);

        return [];
    }

    public function setEnabled(int $userId, bool $enabled): bool
    {
        return $this->locked($userId, fn (): bool => $this->userMetadataModel->save($userId, [
            self::KEYS['enabled'] => $enabled ? '1' : '0',
            self::REVISION => $this->nextRevision($userId),
        ]));
    }

    /** @return array{0: array, 1: array<string, string>} */
    public function validate(int $userId, array $input): array
    {
        $values = $this->get($userId);
        $errors = [];

        if (array_key_exists('enabled', $input)) {
            $values['enabled'] = self::bool($input['enabled']);
        }
        if (array_key_exists('avatars', $input)) {
            $values['avatars'] = self::bool($input['avatars']);
        }
        if (array_key_exists('style', $input)) {
            if (is_string($input['style']) && in_array($input['style'], Masker::STYLES, true)) {
                $values['style'] = $input['style'];
            } else {
                $errors['style'] = t('Choose one of the mask styles.');
            }
        }
        if (array_key_exists('categories', $input)) {
            $categories = is_array($input['categories']) ? $input['categories'] : [];
            if (array_diff($categories, self::CATEGORIES) !== [] || array_filter($categories, 'is_string') !== $categories) {
                $errors['categories'] = t('Unknown category.');
            } else {
                $values['categories'] = array_values(array_intersect(self::CATEGORIES, $categories));
            }
        }
        if (array_key_exists('words', $input)) {
            $words = is_array($input['words']) ? $input['words'] : [];
            $words = array_map(static fn ($w) => is_string($w) ? trim($w) : $w, $words);
            $words = array_values(array_filter($words, static fn ($w) => $w !== ''));
            $error = self::wordsError($words);
            if ($error !== null) {
                $errors['words'] = $error;
            } else {
                $values['words'] = array_values(array_unique($words));
            }
        }
        if (array_key_exists('hidden', $input)) {
            $allowed = $this->accessibleProjectIds($userId);
            $hidden = [];
            foreach (is_array($input['hidden']) ? $input['hidden'] : [] as $id) {
                $id = is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : 0;
                if ($id > 0 && in_array($id, $allowed, true) && !in_array($id, $hidden, true)) {
                    $hidden[] = $id;
                }
            }
            if (strlen(implode(',', $hidden)) > self::VALUE_MAX) {
                $errors['hidden'] = t('Too many hidden projects.');
            } else {
                $values['hidden'] = $hidden;
            }
        }

        return [$values, $errors];
    }

    /**
     * Projects the user could pick to hide: every project for an application admin (they see them all), otherwise
     * the projects they belong to directly or through a group. Uses core's model, never Veil's filtered one, so a
     * save while privacy is on keeps the projects that are hidden at that moment.
     *
     * @return list<int>
     */
    public function accessibleProjectIds(int $userId): array
    {
        $user = $this->userModel->getById($userId);
        if (empty($user)) {
            return [];
        }
        if (($user['role'] ?? '') === Role::APP_ADMIN) {
            return array_map('intval', $this->db->table(ProjectModel::TABLE)->findAllByColumn('id'));
        }

        return array_map('intval', array_keys((new ProjectUserRoleModel($this->container))->getProjectsByUser($userId)));
    }

    /**
     * The projects the user could hide, id => name, sorted by name. Names come from core's tables, so the settings
     * page (rendered only while privacy is off) lists every candidate.
     *
     * @return array<int, string>
     */
    public function accessibleProjects(int $userId): array
    {
        $ids = $this->accessibleProjectIds($userId);
        if ($ids === []) {
            return [];
        }
        $names = $this->db->hashtable(ProjectModel::TABLE)->in('id', $ids)->asc('name')->getAll('id', 'name');

        return array_map('strval', $names);
    }

    private static function wordsError(array $words): ?string
    {
        if (count($words) > self::MAX_WORDS) {
            return t('At most %d words.', self::MAX_WORDS);
        }
        foreach ($words as $word) {
            if (!is_string($word) || !mb_check_encoding($word, 'UTF-8')) {
                return t('Words must be text.');
            }
            $length = mb_strlen($word);
            if ($length < self::WORD_MIN || $length > self::WORD_MAX) {
                return t('Each word must be %d to %d characters.', self::WORD_MIN, self::WORD_MAX);
            }
        }
        if (strlen(self::encodeWords($words)) > self::VALUE_MAX) {
            return t('Too many words: shorten the list.');
        }

        return null;
    }

    private static function encodeWords(array $words): string
    {
        return (string) json_encode(array_values($words), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function bool(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'on' || $value === 'true';
    }

    /** @return list<string> */
    private static function splitList(string $value): array
    {
        return $value === '' ? [] : explode(',', $value);
    }

    /** @return list<int> */
    private static function ids(string $value): array
    {
        $ids = [];
        foreach (self::splitList($value) as $part) {
            if (!ctype_digit($part)) {
                return [];
            }
            $ids[] = (int) $part;
        }

        return $ids;
    }
}
