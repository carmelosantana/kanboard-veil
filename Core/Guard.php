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
            if ($this->request->isSafeRedirectUri($path)) {
                return $path;
            }
        }

        return $this->helper->url->to('DashboardController', 'show');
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
