<?php

namespace Kanboard\Plugin\Veil\Model;

use Kanboard\Core\Base;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\TaskModel;
use Kanboard\Core\Security\Role;
use Kanboard\Model\UserModel;
use Kanboard\Plugin\Veil\Core\Matcher;
use Pimple\Container;

/**
 * The terms to mask for one user and request (spec R3), from rows that user can already see. One projected query
 * per source; task titles are capped.
 */
class Dictionary extends Base
{
    public const TITLE_CAP = 5000;

    public function __construct(Container $container, private int $titleCap = self::TITLE_CAP)
    {
        parent::__construct($container);
    }

    public function matcher(int $userId, array $settings): Matcher
    {
        $categories = $settings['categories'] ?? [];

        return new Matcher(
            $this->terms($userId, $settings),
            contact: in_array('contact', $categories, true),
            money: in_array('money', $categories, true),
        );
    }

    /** @return list<string> */
    public function terms(int $userId, array $settings): array
    {
        $categories = $settings['categories'] ?? [];
        $on = static fn (string $c): bool => in_array($c, $categories, true);
        $terms = [];

        if ($on('people')) {
            $reserved = $this->reservedWords();
            foreach ($this->db->table(UserModel::TABLE)->columns('name', 'username', 'email')->findAll() as $user) {
                foreach (['name', 'email'] as $field) {
                    if (!empty($user[$field])) {
                        $terms[] = $user[$field];
                    }
                }
                if (!empty($user['username']) && !isset($reserved[mb_strtolower($user['username'])])) {
                    $terms[] = $user['username'];
                }
                foreach (preg_split('/\s+/u', trim((string) $user['name'])) ?: [] as $part) {
                    if (mb_strlen($part) >= Matcher::MIN_TERM_LENGTH && !isset($reserved[mb_strtolower($part)])) {
                        $terms[] = $part;
                    }
                }
            }
        }

        $accessible = null;
        $accessibleIds = function () use (&$accessible, $userId): array {
            return $accessible ??= (new VeilSettings($this->container))->accessibleProjectIds($userId);
        };

        if ($on('projects') && $accessibleIds() !== []) {
            array_push($terms, ...$this->db->table(ProjectModel::TABLE)->in('id', $accessibleIds())->findAllByColumn('name'));
        }

        $hidden = array_values(array_map('intval', $settings['hidden'] ?? []));
        if ($hidden !== []) {
            array_push($terms, ...$this->db->table(ProjectModel::TABLE)->in('id', $hidden)->findAllByColumn('name'));
            array_push($terms, ...$this->db->table(TaskModel::TABLE)->in('project_id', $hidden)
                ->desc('date_modification')->limit($this->titleCap)->findAllByColumn('title'));
        }

        if ($on('titles') && $accessibleIds() !== []) {
            array_push($terms, ...$this->db->table(TaskModel::TABLE)
                ->in('project_id', $accessibleIds())
                ->eq('is_active', TaskModel::STATUS_OPEN)
                ->desc('date_modification')
                ->limit($this->titleCap)
                ->findAllByColumn('title'));
        }

        if ($on('words')) {
            array_push($terms, ...($settings['words'] ?? []));
        }

        $terms = array_values(array_unique(array_filter(array_map('strval', $terms), static fn ($t) => trim($t) !== '')));

        return $terms;
    }

    /**
     * Words that Kanboard uses as identifiers in form values (roles such as app-admin, colours such as brown).
     * A username or name part equal to one would mask those values and lock ordinary forms, so it is not a term
     * on its own; the full name and email still are.
     *
     * @return array<string, true>
     */
    private function reservedWords(): array
    {
        $words = [];
        foreach ((new \ReflectionClass(Role::class))->getConstants() as $role) {
            foreach (preg_split('/[-_]/', (string) $role) ?: [] as $part) {
                $words[$part] = true;
            }
        }
        foreach (array_keys($this->colorModel->getList()) as $color) {
            foreach (preg_split('/[-_]/', (string) $color) ?: [] as $part) {
                $words[$part] = true;
            }
        }

        return $words;
    }
}
