<?php

namespace Kanboard\Plugin\Veil\Core;

use Kanboard\Core\Base;

/** Request checks that run before the controller while privacy is on (spec R5, R6). */
class Guard extends Base
{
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
