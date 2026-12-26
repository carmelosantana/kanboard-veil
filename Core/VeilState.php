<?php

namespace Kanboard\Plugin\Veil\Core;

use Kanboard\Core\Base;

/**
 * Whether privacy mode applies to this request (spec R1).
 *
 * Exclusions come from the router and are fixed for the request. Activity depends on the signed-in user, who may be
 * signed in after app.bootstrap (remember-me runs in the authentication middleware), so it is never cached while no
 * user is known.
 */
class VeilState extends Base
{
    /** Core controllers that send files, feeds or calendars: never masked or filtered. */
    public const EXCLUDED_CONTROLLERS = [
        'ICalendarController',
        'FeedController',
        'ExportController',
        'FileViewerController',
        'AvatarFileController',
    ];
    public const EXCLUDED_PLUGINS = ['McpServer'];

    public bool $zonesUnavailable = false;

    private ?bool $excluded = null;
    /** @var array<int, array{0: array, 1: int}> settings and their revision, read together */
    private array $snapshots = [];

    public function excluded(): bool
    {
        if ($this->excluded === null) {
            $controller = (string) $this->router->getController();
            $plugin = (string) $this->router->getPlugin();
            $this->excluded = $controller === ''
                || in_array($plugin, self::EXCLUDED_PLUGINS, true)
                || ($plugin === '' && in_array($controller, self::EXCLUDED_CONTROLLERS, true));
        }

        return $this->excluded;
    }

    public function userId(): int
    {
        return (int) $this->userSession->getId();
    }

    public function active(): bool
    {
        if ($this->excluded()) {
            return false;
        }
        $userId = $this->userId();

        return $userId > 0 && $this->settings()['enabled'];
    }

    public function isCurrentUser(mixed $userId): bool
    {
        return $this->active() && (int) $userId === $this->userId();
    }

    /** The current user's settings; defaults when nobody is signed in. */
    public function settings(): array
    {
        return $this->snapshot()[0];
    }

    /** The revision that belongs to settings(), even when another tab has changed the mode since. */
    public function revision(): int
    {
        return $this->snapshot()[1];
    }

    /** @return array{0: array, 1: int} */
    private function snapshot(): array
    {
        $userId = $this->userId();
        if ($userId <= 0) {
            return $this->veilSettings->snapshot(0);
        }

        return $this->snapshots[$userId] ??= $this->veilSettings->snapshot($userId);
    }

    /** @return list<int> */
    public function hiddenIds(): array
    {
        return $this->active() ? $this->settings()['hidden'] : [];
    }

    public function zonesWanted(): bool
    {
        return $this->active() && in_array('descriptions', $this->settings()['categories'], true);
    }

    public function forget(): void
    {
        $this->snapshots = [];
    }
}
