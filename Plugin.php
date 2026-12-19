<?php

namespace Kanboard\Plugin\Veil;

use Kanboard\Core\Plugin\Base;

/**
 * Veil: a per-user privacy mode for screen-sharing. While it is on, sensitive text is masked in the response body
 * before it leaves the server, chosen projects are hidden and forms holding masked values are read-only.
 * Spec: docs/specs/2026-12-19-veil-design.md in the harness.
 */
class Plugin extends Base
{
    public function initialize()
    {
    }

    public function getPluginName()
    {
        return 'Veil';
    }

    public function getPluginDescription()
    {
        return t('Privacy mode for screen-sharing: masks names, contacts and chosen words, and hides projects you pick, for you only.');
    }

    public function getPluginAuthor()
    {
        return 'Carmelo Santana';
    }

    public function getPluginVersion()
    {
        return '1.0.0';
    }

    public function getPluginHomepage()
    {
        return 'https://github.com/carmelosantana/kanboard-veil';
    }

    public function getPluginLicense()
    {
        return 'MIT';
    }

    public function getCompatibleVersion()
    {
        return '>=1.2.47';
    }
}
