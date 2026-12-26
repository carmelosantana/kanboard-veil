<?php

namespace Kanboard\Plugin\Veil\Test;

require_once __DIR__ . '/VeilHarness.php';

use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Core\Security\Role;
use Kanboard\Plugin\Veil\Controller\VeilController;
use PHPUnit\Framework\Attributes\DataProvider;

/** Toggle, settings page and neutral page (spec F1–F3, F5; plan Task 9). */
class VeilControllerTest extends VeilHarness
{
    private int $user;
    private int $other;
    private int $secret;
    private string $html = '';
    private ?int $level = null;

    protected function tearDown(): void
    {
        if ($this->level !== null) {
            $this->endBuffers($this->level);
        }
        parent::tearDown();
    }

    /** Run the request's bootstrap as index.php would, so privacy activates (filtered models, output buffer). */
    private function activate(string $action): void
    {
        $this->route('VeilController', 'Veil', $action);
        $this->level = ob_get_level();
        $this->bootstrap();
        $this->assertNotNull($this->container['veilLifecycle']->filter(), 'privacy should be active');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->boot();
        $this->user = $this->container['userModel']->create(['username' => 'streamer', 'name' => 'Stream Er', 'role' => Role::APP_USER]);
        $this->other = $this->container['userModel']->create(['username' => 'bystander', 'role' => Role::APP_USER]);
        $this->secret = $this->container['projectModel']->create(['name' => 'Secret Garden']);
        $this->container['projectUserRoleModel']->addUser($this->secret, $this->user, Role::PROJECT_MEMBER);
    }

    public function testToggleOnSavesForTheSessionUserAndReturnsToThePage(): void
    {
        $returnTo = '/kanboard/?controller=BoardViewController&action=show&project_id=7';
        $response = $this->request('toggle', ['mode' => 'on'], ['return_to' => $returnTo]);
        $response->expects($this->once())->method('redirect')->with($returnTo);

        $this->controller()->toggle();

        $this->assertTrue($this->settings($this->user)['enabled']);
        $this->assertFalse($this->settings($this->other)['enabled']);
    }

    public function testToggleOffFallsBackToTheDashboardForAnExternalReturnUrl(): void
    {
        $this->enable($this->user);
        $response = $this->request('toggle', ['mode' => 'off'], ['return_to' => '//outside.example/']);
        $response->expects($this->once())->method('redirect')->with($this->dashboard());

        $this->controller()->toggle();

        $this->assertFalse($this->settings($this->user)['enabled']);
    }

    public function testToggleRejectsAnUnknownModeWithoutWriting(): void
    {
        $response = $this->request('toggle', ['mode' => 'maybe']);
        $response->expects($this->once())->method('json')->with(['error' => 'Unknown privacy mode'], 400);

        $this->controller()->toggle();

        $this->assertFalse($this->container['userMetadataModel']->exists($this->user, 'veil_enabled'));
    }

    public function testToggleWithoutATokenIsForbiddenWithoutWriting(): void
    {
        $this->request('toggle', ['mode' => 'on'], csrf: false);

        $this->assertForbidden(fn () => $this->controller()->toggle());
        $this->assertFalse($this->container['userMetadataModel']->exists($this->user, 'veil_enabled'));
    }

    public function testToggleOverGetWithoutTheLinkTokenIsForbiddenWithoutWriting(): void
    {
        $this->request('toggle', ['mode' => 'on'], csrf: false, method: 'GET');

        $this->assertForbidden(fn () => $this->controller()->toggle());
        $this->assertFalse($this->container['userMetadataModel']->exists($this->user, 'veil_enabled'));
    }

    public function testToggleOverGetWithTheLinkTokenWorksLikeCoresLogoutLink(): void
    {
        // Core's dropdown removes its menu before a form inside it can submit, so the fallback item is a link.
        $returnTo = '/kanboard/?controller=TaskViewController&action=show&task_id=3';
        $response = $this->request('toggle', [
            'mode' => 'on', 'csrf_token' => $this->container['token']->getCSRFToken(), 'return_to' => $returnTo,
        ], csrf: false, method: 'GET');
        $response->expects($this->once())->method('redirect')->with($returnTo);

        $this->controller()->toggle();

        $this->assertTrue($this->settings($this->user)['enabled']);
    }

    public function testToggleForAnotherUserIsForbiddenWithoutWriting(): void
    {
        $this->request('toggle', ['mode' => 'on', 'user_id' => (string) $this->other]);

        $this->assertForbidden(fn () => $this->controller()->toggle());
        $this->assertFalse($this->container['userMetadataModel']->exists($this->other, 'veil_enabled'));
        $this->assertFalse($this->container['userMetadataModel']->exists($this->user, 'veil_enabled'));
    }

    public function testAGuestCannotToggle(): void
    {
        $this->request('toggle', ['mode' => 'on'], signedIn: false);

        $this->assertForbidden(fn () => $this->controller()->toggle());
    }

    public function testAnotherUsersSettingsPageIsForbiddenEvenForAnAdmin(): void
    {
        $this->request('show', ['user_id' => (string) $this->user], as: 1, method: 'GET');

        $this->assertForbidden(fn () => $this->controller()->show());
    }

    public function testTheSettingsPageWhileOffShowsWordsAndTheProjectPicker(): void
    {
        $this->container['veilSettings']->save($this->user, ['words' => ['Zephyr Ltd'], 'hidden' => [$this->secret]]);
        $this->request('show', method: 'GET');

        $this->controller()->show();

        $this->assertStringContainsString('Zephyr Ltd', $this->html);
        $this->assertStringContainsString('Secret Garden', $this->html);
        $this->assertMatchesRegularExpression('~<input[^>]+name="hidden\[\]"[^>]+value="' . $this->secret . '"[^>]+checked~', $this->html);
    }

    public function testTheSettingsPageWhileOnNamesNoSavedWordOrHiddenProject(): void
    {
        $this->enable($this->user, ['words' => ['Zephyr Ltd'], 'hidden' => [$this->secret]]);
        $this->request('show', method: 'GET');
        $this->activate('show');

        $this->controller()->show();

        $this->assertStringNotContainsString('Zephyr', $this->html);
        $this->assertStringNotContainsString('Secret Garden', $this->html);
        $this->assertStringNotContainsString('name="hidden[]"', $this->html);
        $this->assertStringContainsString('1 saved word', $this->html);
        $this->assertStringContainsString('1 hidden project', $this->html);
    }

    public function testSaveWithoutATokenIsForbiddenWithoutWriting(): void
    {
        $this->request('save', [], ['style' => 'ascii'], csrf: false);

        $this->assertForbidden(fn () => $this->controller()->save());
        $this->assertFalse($this->container['userMetadataModel']->exists($this->user, 'veil_style'));
    }

    public function testSaveOverGetIsRefused(): void
    {
        $response = $this->request('save', ['style' => 'ascii'], method: 'GET');
        $response->expects($this->once())->method('withHeader')->with('Allow', 'POST')->willReturnSelf();
        $response->expects($this->once())->method('status')->with(405);

        $this->controller()->save();

        $this->assertFalse($this->container['userMetadataModel']->exists($this->user, 'veil_style'));
    }

    public function testSaveForAnotherUserIsForbiddenWithoutWriting(): void
    {
        $this->request('save', ['user_id' => (string) $this->other], ['style' => 'ascii']);

        $this->assertForbidden(fn () => $this->controller()->save());
        $this->assertFalse($this->container['userMetadataModel']->exists($this->other, 'veil_style'));
    }

    public function testSaveKeepsOmittedFieldsAndReturnsToTheSettingsPage(): void
    {
        $this->container['veilSettings']->save($this->user, ['words' => ['Zephyr Ltd'], 'hidden' => [$this->secret]]);
        $response = $this->request('save', [], ['style' => 'ascii']);
        $response->expects($this->once())->method('redirect')
            ->with($this->container['helper']->url->to('VeilController', 'show', ['plugin' => 'Veil']));

        $this->controller()->save();

        $settings = $this->settings($this->user);
        $this->assertSame('ascii', $settings['style']);
        $this->assertSame(['Zephyr Ltd'], $settings['words']);
        $this->assertSame([$this->secret], $settings['hidden']);
    }

    public function testTheFullFormWhileOffReplacesWordsCategoriesAndHiddenProjects(): void
    {
        $this->container['veilSettings']->save($this->user, ['words' => ['Zephyr Ltd'], 'hidden' => [$this->secret]]);
        $this->request('save', [], [
            'enabled' => '0', 'avatars' => '0', 'style' => 'first',
            'categories' => ['', 'people', 'money'], 'words' => "Acme Corp\r\n\r\nGlobex  ", 'hidden' => [''],
        ]);

        $this->controller()->save();

        $settings = $this->settings($this->user);
        $this->assertSame(['people', 'money'], $settings['categories']);
        $this->assertSame(['Acme Corp', 'Globex'], $settings['words']);
        $this->assertSame([], $settings['hidden']);
        $this->assertFalse($settings['avatars']);
    }

    public function testWhileOnWordsAreAppendOnlyAndHiddenProjectsCannotChange(): void
    {
        $this->enable($this->user, ['words' => ['Zephyr Ltd'], 'hidden' => [$this->secret]]);
        $this->request('save', [], ['words' => "Acme Corp\nZephyr Ltd", 'hidden' => ['']]);

        $this->controller()->save();

        $settings = $this->settings($this->user);
        $this->assertSame(['Zephyr Ltd', 'Acme Corp'], $settings['words']);
        $this->assertSame([$this->secret], $settings['hidden']);
    }

    public function testFieldErrorsReRenderTheFormWithoutWriting(): void
    {
        $this->container['veilSettings']->save($this->user, ['style' => 'blur']);
        $response = $this->request('save', [], ['style' => 'sparkles', 'words' => 'ok']);
        $response->expects($this->never())->method('redirect');

        $this->controller()->save();

        $this->assertSame('blur', $this->settings($this->user)['style']);
        $this->assertStringContainsString('Choose one of the mask styles.', $this->html);
        $this->assertStringContainsString('Each word must be 3 to 64 characters.', $this->html);
    }

    public function testTheNeutralPageNamesNothing(): void
    {
        $this->enable($this->user, ['hidden' => [$this->secret]]);
        $this->request('hidden', ['project_id' => (string) $this->secret], method: 'GET');
        $this->activate('hidden');

        $this->controller()->hidden();

        $this->assertStringContainsString('This is hidden while privacy is on', $this->html);
        $this->assertStringNotContainsString('Secret Garden', $this->html);
    }

    public function testTheNeutralPageSendsYouBackToTheHiddenPageOncePrivacyIsOff(): void
    {
        $page = '/kanboard/?controller=BoardViewController&action=show&project_id=' . $this->secret;
        $this->enable($this->user, ['hidden' => [$this->secret]]);
        $ticket = $this->visitHiddenProject($page);
        $this->assertNotEmpty($ticket, 'Each hidden tab needs an opaque return key');

        $this->container['veilSettings']->setEnabled($this->user, false);
        $this->container['veilState']->forget();
        $response = $this->request('hidden', ['back' => $ticket], method: 'GET');
        $response->expects($this->once())->method('redirect')->with($page);
        $response->expects($this->never())->method('html');

        $this->controller()->hidden();
    }

    public function testTheNeutralPageGoesToTheDashboardWhenPrivacyIsOffAndNothingWasHidden(): void
    {
        $response = $this->request('hidden', method: 'GET');
        $response->expects($this->once())->method('redirect')->with($this->dashboard());

        $this->controller()->hidden();
    }

    public function testANonStringReturnKeyFallsBackToTheDashboard(): void
    {
        $response = $this->request('hidden', ['back' => ['missing']], method: 'GET');
        $response->expects($this->once())->method('redirect')->with($this->dashboard());

        $this->controller()->hidden();
    }

    public function testARefusedBackgroundRequestIsNotRememberedAsAPage(): void
    {
        $this->enable($this->user, ['hidden' => [$this->secret]]);
        $this->visitHiddenProject('/kanboard/?controller=BoardAjaxController&action=check&project_id=' . $this->secret, ajax: true);

        $this->container['veilSettings']->setEnabled($this->user, false);
        $this->container['veilState']->forget();
        $response = $this->request('hidden', method: 'GET');
        $response->expects($this->once())->method('redirect')->with($this->dashboard());

        $this->controller()->hidden();
    }

    /** @return array<string, array{string, string, array<string, string>}> */
    public static function pagesThatAreNotPlainViews(): array
    {
        return [
            'project removal' => ['ProjectStatusController', 'remove', '&csrf_token=abc'],
            'token on a view' => ['BoardViewController', 'show', '&csrf_token=abc'],
            'encoded token' => ['BoardViewController', 'show', '&csrf%5Ftoken=abc'],
            'unknown action without a token' => ['TaskStatusController', 'close', ''],
        ];
    }

    #[DataProvider('pagesThatAreNotPlainViews')]
    public function testARememberedPageNeverRepeatsAChange(string $controller, string $action, string $extra): void
    {
        $this->enable($this->user, ['hidden' => [$this->secret]]);
        $uri = "/kanboard/?controller=$controller&action=$action&project_id={$this->secret}$extra";
        $ticket = $this->visitHiddenProject($uri, controller: $controller, action: $action);

        $this->container['veilSettings']->setEnabled($this->user, false);
        $this->container['veilState']->forget();
        $response = $this->request('hidden', ['back' => $ticket], method: 'GET');
        $response->expects($this->once())->method('redirect')->with(
            $this->container['helper']->url->to('BoardViewController', 'show', ['project_id' => $this->secret])
        );

        $this->controller()->hidden();
    }

    public function testAPluginPageOfAHiddenProjectReturnsToTheBoard(): void
    {
        $this->enable($this->user, ['hidden' => [$this->secret]]);
        $uri = "/kanboard/?controller=BoardViewController&action=show&plugin=Other&project_id={$this->secret}";
        $ticket = $this->visitHiddenProject($uri, plugin: 'Other');

        $this->container['veilSettings']->setEnabled($this->user, false);
        $this->container['veilState']->forget();
        $response = $this->request('hidden', ['back' => $ticket], method: 'GET');
        $response->expects($this->once())->method('redirect')->with(
            $this->container['helper']->url->to('BoardViewController', 'show', ['project_id' => $this->secret])
        );

        $this->controller()->hidden();
    }

    public function testToggleNeverReturnsToAnAddressThatCarriesAToken(): void
    {
        $response = $this->request('toggle', ['mode' => 'on'], [
            'return_to' => '/kanboard/?controller=ProjectStatusController&action=remove&project_id=1&csrf%5Ftoken=abc',
        ]);
        $response->expects($this->once())->method('redirect')->with($this->dashboard());

        $this->controller()->toggle();
    }

    public function testCleanRoutesResolveToTheController(): void
    {
        $this->container['route']->enable();
        $this->boot();
        $route = $this->container['route'];

        $this->assertSame(['controller' => 'VeilController', 'action' => 'show', 'plugin' => 'Veil'], $route->findRoute('privacy'));
        $this->assertSame(['controller' => 'VeilController', 'action' => 'hidden', 'plugin' => 'Veil'], $route->findRoute('privacy/hidden'));
        $this->assertSame(['controller' => 'VeilController', 'action' => 'toggle', 'plugin' => 'Veil'], $route->findRoute('privacy/toggle/on'));
        $this->assertSame('on', $this->container['request']->getStringParam('mode'));
    }

    /** A direct visit to the hidden project, as index.php would run it: Veil answers with the neutral page. */
    private function visitHiddenProject(
        string $uri,
        bool $ajax = false,
        string $controller = 'BoardViewController',
        string $action = 'show',
        string $plugin = '',
    ): string {
        $this->signIn($this->user);
        $this->route($controller, $plugin, $action);
        unset($this->container['request']);
        $this->container['request'] = new Request($this->container, [
            'REQUEST_METHOD' => 'GET', 'PHP_SELF' => '/kanboard/index.php', 'REQUEST_URI' => $uri,
        ] + ($ajax ? ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : []), ['project_id' => (string) $this->secret]);
        $response = $this->createMock(Response::class);
        $ticket = '';
        $response->expects($this->once())->method('redirect')
            ->willReturnCallback(function ($url) use (&$ticket, $ajax) {
                $this->assertStringContainsString('hidden', $url);
                $this->assertStringNotContainsString('project_id', $url);
                parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
                $ticket = $params['back'] ?? '';
                if ($ajax) {
                    $this->assertSame('', $ticket);
                }
            });
        unset($this->container['response']);
        $this->container['response'] = $response;
        $this->bootstrap();
        $this->route('VeilController', 'Veil', 'hidden');
        return $ticket;
    }

    private function controller(): VeilController
    {
        return new VeilController($this->container);
    }

    private function settings(int $userId): array
    {
        return $this->container['veilSettings']->get($userId);
    }

    private function dashboard(): string
    {
        return $this->container['helper']->url->to('DashboardController', 'show');
    }

    private function assertForbidden(callable $call): void
    {
        try {
            $call();
            $this->fail('Expected AccessForbiddenException');
        } catch (AccessForbiddenException) {
            $this->addToAssertionCount(1);
        }
    }

    private function request(
        string $action,
        array $get = [],
        array $post = [],
        bool $csrf = true,
        string $method = 'POST',
        bool $signedIn = true,
        ?int $as = null
    ): Response {
        if ($signedIn) {
            $this->signIn($as ?? $this->user);
        }
        if ($csrf) {
            $post['csrf_token'] = $this->container['token']->getCSRFToken();
        }
        unset($this->container['request']);
        $this->container['request'] = new Request($this->container, [
            'REQUEST_METHOD' => $method,
            'PHP_SELF' => '/kanboard/index.php',
            'REQUEST_URI' => '/kanboard/?controller=VeilController&action=' . $action . '&plugin=Veil',
        ], $get + ['controller' => 'VeilController', 'action' => $action, 'plugin' => 'Veil'], $post);

        $response = $this->createMock(Response::class);
        $response->method('html')->willReturnCallback(function ($html) {
            $this->html = (string) $html;
        });
        unset($this->container['response']);
        $this->container['response'] = $response;

        return $response;
    }
}
