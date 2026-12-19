<?php

namespace Kanboard\Plugin\Veil\Test;

use PHPUnit\Framework\Attributes\DataProvider;

class VeilStateTest extends VeilHarness
{
    public static function excluded(): array
    {
        return [
            'json-rpc, cli, jobs (no route)' => ['', ''],
            'mcp server routes'              => ['McpController', 'McpServer'],
            'ical'                           => ['ICalendarController', ''],
            'feed'                           => ['FeedController', ''],
            'export'                         => ['ExportController', ''],
            'file viewer'                    => ['FileViewerController', ''],
            'avatar file'                    => ['AvatarFileController', ''],
        ];
    }

    #[DataProvider('excluded')]
    public function testExcludedChannelsAreNeverActive(string $controller, string $plugin): void
    {
        $this->route($controller, $plugin);
        $this->boot();
        $this->enable(1);
        $this->signIn(1);

        $this->assertTrue($this->container['veilState']->excluded());
        $this->assertFalse($this->container['veilState']->active());
    }

    public function testActiveOnlyForASignedInUserWithPrivacyOn(): void
    {
        $this->route('BoardViewController');
        $this->boot();
        $state = $this->container['veilState'];

        $this->assertFalse($state->active(), 'nobody signed in');
        $this->enable(1);
        $this->assertFalse($state->active(), 'still nobody signed in; not cached as false');
        $this->signIn(1);
        $this->assertTrue($state->active(), 'signed in later in the same request');
        $this->assertTrue($state->isCurrentUser(1));
        $this->assertFalse($state->isCurrentUser(2));
    }

    public function testDisabledUserIsNotActive(): void
    {
        $this->route('BoardViewController');
        $this->boot();
        $this->signIn(1);

        $this->assertFalse($this->container['veilState']->active());
        $this->assertSame([], $this->container['veilState']->hiddenIds());
    }

    public function testZonesWantedFollowsTheDescriptionsCategory(): void
    {
        $this->route('TaskViewController');
        $this->boot();
        $this->signIn(1);
        $this->enable(1, ['categories' => ['people']]);
        $this->assertFalse($this->container['veilState']->zonesWanted());

        $this->container['veilState']->forget();
        $this->enable(1, ['categories' => ['descriptions']]);
        $this->assertTrue($this->container['veilState']->zonesWanted());
    }
}
