<?php

namespace Kanboard\Plugin\Veil\Test;

use Kanboard\Plugin\Steward\Helper\StewardTextHelper;
use Kanboard\Plugin\Veil\Core\Scrubber;

class WiringTest extends VeilHarness
{
    public function testStylesheetIsRegisteredSitewide(): void
    {
        $this->boot();

        $this->assertContains(['template' => 'plugins/Veil/Assets/css/veil.css'], $this->container['hook']->getListeners('template:layout:css'));
    }

    public function testMarkdownZonesOnlyWhenActiveDescriptionsOnAndNotPublic(): void
    {
        $this->route('TaskViewController');
        $this->boot();
        $this->signIn(1);
        $this->bootstrap();
        $text = $this->container['helper']->text;

        $this->assertStringNotContainsString('veil:zone', $text->markdown('**x**'), 'privacy off');

        $this->enable(1, ['categories' => ['descriptions']]);
        $this->container['veilState']->forget();
        $this->assertStringStartsWith(Scrubber::ZONE_OPEN, $text->markdown('**x**'));
        $this->assertStringEndsWith(Scrubber::ZONE_CLOSE, $text->markdown('**x**'));
        $this->assertStringNotContainsString('veil:zone', $text->markdown('**x**', true), 'public links and notification emails');
    }

    public function testStewardsTextHelperIsKeptWhenItsMarkdownFeatureIsOn(): void
    {
        if (!class_exists(StewardTextHelper::class)) {
            $this->markTestSkipped('Steward is not installed beside Veil.');
        }
        $this->container['stewardFeatures'] = new class {
            public function isEnabled(string $feature): bool
            {
                return $feature === 'markdown';
            }
        };
        $this->route('TaskViewController');
        $this->boot();
        $this->bootstrap();

        $text = $this->container['helper']->text;
        $this->assertInstanceOf(StewardTextHelper::class, $text);
        $this->assertTrue(method_exists($text, 'markdownPublic'));
    }

    public function testAFrozenTextHelperIsReportedNotFatal(): void
    {
        $this->route('TaskViewController');
        $this->container['helper']->text->e('resolve it now');
        $this->boot();
        $this->bootstrap();

        $this->assertTrue($this->container['veilState']->zonesUnavailable);
    }

    public function testPrivacyOffStartsNoBuffer(): void
    {
        $this->route('BoardViewController');
        $this->boot();
        $this->signIn(1);
        $level = ob_get_level();
        $this->bootstrap();

        $this->assertSame($level, ob_get_level());
    }

    public function testPrivacyOnStartsTheBufferWithRootAttributes(): void
    {
        $this->route('BoardViewController');
        $this->boot();
        $this->container['userModel']->update(['id' => 1, 'name' => 'Ada Streamer']);
        $this->enable(1, ['style' => 'first', 'avatars' => true, 'categories' => ['people']]);
        $this->signIn(1);
        $level = ob_get_level();
        $this->bootstrap();

        $this->assertSame($level + 1, ob_get_level());
        echo '<!DOCTYPE html><html lang="en"><body><p>Streamer</p></body></html>';
        $this->container['veilLifecycle']->filter()->flushFromShutdown();
        $this->assertSame($level, ob_get_level());
        $this->expectOutputRegex('#<html lang="en" data-veil="on" data-veil-style="first" data-veil-avatars><body><p><span class="veil-mask veil-first"#');
    }

    public function testExcludedRequestsStartNothingAndKeepCoreTextHelper(): void
    {
        $this->route('', '');
        $this->boot();
        $this->enable(1);
        $this->signIn(1);
        $level = ob_get_level();
        $this->bootstrap();

        $this->assertSame($level, ob_get_level());
        $this->assertSame(\Kanboard\Helper\TextHelper::class, get_class($this->container['helper']->text));
    }

    public function testSignInAfterBootstrapStartsTheBufferOnAuthSuccess(): void
    {
        $this->route('DashboardController');
        $this->boot();
        $this->enable(1);
        $level = ob_get_level();
        $this->bootstrap();
        $this->assertSame($level, ob_get_level(), 'no user at bootstrap');

        $this->signIn(1);
        $this->container['dispatcher']->dispatch(new \Kanboard\Event\AuthSuccessEvent('RememberMe'), 'auth.success');
        $this->assertSame($level + 1, ob_get_level());
        $this->endBuffers($level);
    }

    public function testAHiddenProjectVisitIsRedirectedToTheNeutralPageWithoutBuffering(): void
    {
        $secret = $this->container['projectModel']->create(['name' => 'Secret'], 1, true);
        $this->route('BoardViewController');
        $this->container['request'] = new \Kanboard\Core\Http\Request($this->container, [], ['project_id' => (string) $secret]);
        $this->boot();
        $this->enable(1, ['hidden' => [$secret]]);
        $this->signIn(1);
        $response = $this->createMock(\Kanboard\Core\Http\Response::class);
        $response->expects($this->once())->method('redirect')->with($this->stringContains('hidden'));
        unset($this->container['response']);
        $this->container['response'] = $response;
        $level = ob_get_level();

        $this->bootstrap();

        $this->assertSame($level, ob_get_level());
    }
}
