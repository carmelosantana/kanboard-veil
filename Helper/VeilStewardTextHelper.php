<?php

namespace Kanboard\Plugin\Veil\Helper;

use Kanboard\Plugin\Steward\Helper\StewardTextHelper;
use Kanboard\Plugin\Veil\Core\MarkdownZone;

/** Used only when Steward's markdown feature is on, so Steward's rendering (and markdownPublic) is kept. */
class VeilStewardTextHelper extends StewardTextHelper
{
    use MarkdownZone;
}
