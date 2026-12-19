<?php

namespace Kanboard\Plugin\Veil\Core;

/**
 * Wraps Markdown output in zone markers while privacy is on and descriptions are masked (spec R3). Public links pass
 * $isPublicLink = true, and so do notification templates, so emails rendered during a request carry no markers.
 */
trait MarkdownZone
{
    public function markdown($text, $isPublicLink = false)
    {
        $html = parent::markdown($text, $isPublicLink);
        if ($isPublicLink || !isset($this->container['veilState']) || !$this->container['veilState']->zonesWanted()) {
            return $html;
        }

        return Scrubber::ZONE_OPEN . $html . Scrubber::ZONE_CLOSE;
    }
}
