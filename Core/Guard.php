<?php

namespace Kanboard\Plugin\Veil\Core;

use Kanboard\Core\Base;

/** Request checks that run before the controller while privacy is on (spec R5, R6). */
class Guard extends Base
{
    /** A run of mask glyphs as Masker writes them: blocks, dots, shades. */
    private const MASK_RUN = '/[█•▒]{3,}/u';

    /** Controllers whose saves never carry masked values. */
    private const EXEMPT = [
        'Veil' => ['*'],
        'Harbor' => ['ThemeController', 'DensityController', 'KeysController'],
    ];

    /** Core pages that only show something, so opening one again later is safe. */
    private const VIEWS = [
        'BoardViewController' => ['show'],
        'TaskListController' => ['show'],
        'TaskViewController' => ['show'],
        'ProjectOverviewController' => ['show'],
        'ProjectViewController' => ['show'],
        'ActivityController' => ['project', 'task'],
    ];

    /**
     * Spec R5: while privacy is on, a state-changing request from a locked form, or carrying mask glyphs anywhere in
     * its form fields or JSON body, is refused before the controller runs.
     */
    public function isRefusedSave(): bool
    {
        if (!in_array($this->request->getMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true) || !$this->veilState->active()) {
            return false;
        }
        $exempt = self::EXEMPT[$this->router->getPlugin()] ?? [];
        if (in_array('*', $exempt, true) || in_array($this->router->getController(), $exempt, true)) {
            return false;
        }
        $form = $this->request->getRawFormValues();
        if (($form[Scrubber::MASKED_FIELD] ?? null) === '1') {
            return true;
        }
        $json = json_decode((string) $this->request->getBody(), true);

        return self::carriesMask($form) || (is_array($json) && self::carriesMask($json));
    }

    /** Where to send a refused save: the same-site page it came from, else the dashboard. */
    public function returnPath(): string
    {
        $referer = (string) $this->request->getServerVariable('HTTP_REFERER');
        $parts = parse_url($referer);
        $host = (string) $this->request->getServerVariable('HTTP_HOST');
        if (is_array($parts) && isset($parts['host'], $parts['path']) && $host !== ''
            && strcasecmp($parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : ''), $host) === 0) {
            $path = $parts['path'] . (isset($parts['query']) ? '?' . $parts['query'] : '');
            if ($this->request->isSafeRedirectUri($path) && !self::carriesToken($path)) {
                return $path;
            }
        }

        return $this->helper->url->to('DashboardController', 'show');
    }

    /**
     * Where a hidden request may return to once privacy is off: its own address when it is a plain view, else the
     * task or board it belongs to. Following any other address later could repeat a change such as a removal.
     */
    public function hiddenPage(): string
    {
        $uri = (string) $this->request->getUri();
        $actions = self::VIEWS[$this->router->getController()] ?? [];
        if ((string) $this->router->getPlugin() === '' && in_array($this->router->getAction(), $actions, true) && !self::carriesToken($uri)) {
            return $uri;
        }
        $projectId = $this->request->getIntegerParam('project_id');
        if ($projectId > 0) {
            return $this->helper->url->to('BoardViewController', 'show', ['project_id' => $projectId]);
        }

        return $this->helper->url->to('TaskViewController', 'show', ['task_id' => $this->request->getIntegerParam('task_id')]);
    }

    /** Core changes data over GET only with a CSRF token in the address, so such an address is never followed again. */
    public static function carriesToken(string $uri): bool
    {
        parse_str((string) (explode('?', $uri, 2)[1] ?? ''), $query);

        return array_key_exists('csrf_token', $query);
    }

    private static function carriesMask(array $values): bool
    {
        $found = false;
        array_walk_recursive($values, static function ($value) use (&$found) {
            $found = $found || (is_string($value) && preg_match(self::MASK_RUN, $value) === 1);
        });

        return $found;
    }

    /** A direct visit to a hidden project, or to a task in one. Veil's own pages are never hidden. */
    public function isHiddenRequest(): bool
    {
        $hidden = $this->veilState->hiddenIds();
        if ($hidden === [] || $this->router->getPlugin() === 'Veil') {
            return false;
        }
        $projectId = $this->request->getIntegerParam('project_id');
        if ($projectId > 0 && in_array($projectId, $hidden, true)) {
            return true;
        }
        $taskId = $this->request->getIntegerParam('task_id');
        if ($taskId > 0) {
            $taskProject = (int) $this->taskFinderModel->getProjectId($taskId);

            return in_array($taskProject, $hidden, true);
        }

        return false;
    }
}
