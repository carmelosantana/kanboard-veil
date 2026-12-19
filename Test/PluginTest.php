<?php

namespace Kanboard\Plugin\Veil\Test;

use Kanboard\Plugin\Veil\Plugin;
use PHPUnit\Framework\TestCase;
use Pimple\Container;

class PluginTest extends TestCase
{
    private function manifest(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../plugin.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testVersionMatchesPluginJson(): void
    {
        $this->assertSame($this->manifest()['version'], (new Plugin(new Container()))->getPluginVersion());
    }

    public function testRecommendsHarborWithBareVersionAndRequiresNothing(): void
    {
        $manifest = $this->manifest();
        $this->assertSame([], $manifest['requires']);
        $this->assertCount(1, $manifest['recommends']);
        $this->assertSame('Harbor', $manifest['recommends'][0]['plugin']);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $manifest['recommends'][0]['min_version']);
    }

    public function testCompatibleVersionAndName(): void
    {
        $plugin = new Plugin(new Container());
        $this->assertSame('>=1.2.47', $plugin->getCompatibleVersion());
        $this->assertSame('Veil', $plugin->getPluginName());
        $this->assertSame($this->manifest()['kanboard_version'], $plugin->getCompatibleVersion());
    }
}
