<?php

namespace Kanboard\Plugin\Veil\Helper;

use Kanboard\Core\Base;
use Kanboard\Plugin\Veil\Core\Masker;

/** Template access to the session user's privacy state: `$this->veil->isOn()`. */
class VeilHelper extends Base
{
    public function isOn(): bool
    {
        return $this->veilState->settings()['enabled'];
    }

    /** Which mode change this request was served with; tabs use it to tell a newer mode from an older one. */
    public function revision(): int
    {
        return $this->veilState->revision();
    }

    /** True when another plugin froze the text helper, so Markdown blocks cannot be zoned (spec R4). */
    public function zonesUnavailable(): bool
    {
        return $this->veilState->zonesUnavailable;
    }

    /** A sample of a mask style, for the settings preview. */
    public function sample(string $style): string
    {
        return Masker::html(t('Sample text'), $style, t('Preview'));
    }
}
