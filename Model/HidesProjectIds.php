<?php

namespace Kanboard\Plugin\Veil\Model;

/** getAllIds() feeds the admin project list and the admin "users per project" view (spec R6). */
trait HidesProjectIds
{
    public function getAllIds()
    {
        $ids = parent::getAllIds();
        $hidden = $this->veilState->hiddenIds();

        return $hidden === [] ? $ids : array_values(array_diff($ids, $hidden));
    }
}
