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
