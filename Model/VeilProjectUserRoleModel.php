<?php

namespace Kanboard\Plugin\Veil\Model;

use Kanboard\Model\ProjectModel;
use Kanboard\Model\ProjectUserRoleModel;

/**
 * Drops the current user's hidden projects from the lists that feed the switcher, dashboard, project list, search
 * and activity (spec R6). Only for the signed-in user while privacy is on; roles and authorization are untouched.
 * projectPermissionModel's getActiveProjectIds/getProjectIds read these two methods, so they follow.
 */
class VeilProjectUserRoleModel extends ProjectUserRoleModel
{
    public function getActiveProjectsByUser($user_id)
    {
        return $this->withoutHidden($user_id, parent::getActiveProjectsByUser($user_id));
    }

    public function getProjectsByUser($user_id, $status = [ProjectModel::ACTIVE, ProjectModel::INACTIVE])
    {
        return $this->withoutHidden($user_id, parent::getProjectsByUser($user_id, $status));
    }

    private function withoutHidden(mixed $userId, array $projects): array
    {
        if (!$this->veilState->isCurrentUser($userId)) {
            return $projects;
        }

        return array_diff_key($projects, array_flip($this->veilState->hiddenIds()));
    }
}
