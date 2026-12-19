<?php

namespace Kanboard\Plugin\Veil\Test;

use Kanboard\Plugin\Veil\Core\Guard;

class GuardTest extends VeilHarness
{
    private int $open;
    private int $secret;
    private int $secretTask;
    private int $openTask;

    protected function setUp(): void
    {
        parent::setUp();
        $this->open = $this->container['projectModel']->create(['name' => 'Open'], 1, true);
        $this->secret = $this->container['projectModel']->create(['name' => 'Secret'], 1, true);
        $this->openTask = $this->container['taskCreationModel']->create(['project_id' => $this->open, 'title' => 'a']);
        $this->secretTask = $this->container['taskCreationModel']->create(['project_id' => $this->secret, 'title' => 'b']);
        $this->route('TaskViewController');
        $this->boot();
        $this->enable(1, ['hidden' => [$this->secret]]);
        $this->signIn(1);
    }

    private function guard(array $get): Guard
    {
        $this->container['request'] = new \Kanboard\Core\Http\Request($this->container, [], $get, [], [], []);

        return new Guard($this->container);
    }

    public function testHiddenProjectOrItsTaskIsAHiddenRequest(): void
    {
        $this->assertTrue($this->guard(['project_id' => (string) $this->secret])->isHiddenRequest());
        $this->assertTrue($this->guard(['task_id' => (string) $this->secretTask])->isHiddenRequest());
        $this->assertTrue($this->guard(['project_id' => (string) $this->open, 'task_id' => (string) $this->secretTask])->isHiddenRequest());
    }

    public function testOtherIdsPass(): void
    {
        $this->assertFalse($this->guard(['project_id' => (string) $this->open])->isHiddenRequest());
        $this->assertFalse($this->guard(['task_id' => (string) $this->openTask])->isHiddenRequest());
        $this->assertFalse($this->guard(['task_id' => '99999'])->isHiddenRequest());
        $this->assertFalse($this->guard([])->isHiddenRequest());
    }

    public function testPrivacyOffNeverHides(): void
    {
        $this->container['veilSettings']->setEnabled(1, false);
        $this->container['veilState']->forget();

        $this->assertFalse($this->guard(['project_id' => (string) $this->secret])->isHiddenRequest());
    }

    public function testVeilsOwnPagesAreNeverHidden(): void
    {
        $this->route('VeilController', 'Veil');
        $this->assertFalse($this->guard(['project_id' => (string) $this->secret])->isHiddenRequest());
    }

    private function post(array $post, string $body = '', array $server = []): Guard
    {
        $request = new class($this->container, $server + ['REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'kb.example'], [], $post, [], []) extends \Kanboard\Core\Http\Request {
            public string $body = '';

            public function getBody()
            {
                return $this->body;
            }
        };
        $request->body = $body;
        $this->container['request'] = $request;

        return new Guard($this->container);
    }

    public static function refusedBodies(): array
    {
        return [
            'locked form marker' => [['title' => 'fine', 'veil_masked' => '1'], ''],
            'blocks in a field'  => [['title' => 'Call ████ today'], ''],
            'first-style dots'   => [['owner' => 'D••••••••••••'], ''],
            'shade glyphs'       => [['description' => 'x ▒▒▒▒ y'], ''],
            'nested field'       => [['tags' => ['ok', '█████']], ''],
            'json body'          => [[], '{"values":{"title":"████ ████"}}'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('refusedBodies')]
    public function testMaskedSavesAreRefused(array $post, string $body): void
    {
        $this->assertTrue($this->post($post, $body)->isRefusedSave());
    }

    public function testCleanSavesPass(): void
    {
        $this->assertFalse($this->post(['comment' => 'New comment • with one bullet', 'task_id' => '3'])->isRefusedSave());
        $this->assertFalse($this->post([], '{"task_id":3,"column_id":2,"position":1}')->isRefusedSave(), 'drag-and-drop move');
    }

    public function testExemptControllersPass(): void
    {
        foreach ([['VeilController', 'Veil'], ['DensityController', 'Harbor'], ['ThemeController', 'Harbor'], ['KeysController', 'Harbor']] as [$c, $p]) {
            $this->route($c, $p);
            $this->assertFalse($this->post(['veil_masked' => '1', 'x' => '████'])->isRefusedSave(), $c);
        }
    }

    public function testGetIsNeverRefusedAndPrivacyOffNeverRefuses(): void
    {
        $this->container['request'] = new \Kanboard\Core\Http\Request($this->container, ['REQUEST_METHOD' => 'GET'], ['q' => '████']);
        $this->assertFalse((new Guard($this->container))->isRefusedSave());

        $this->container['veilSettings']->setEnabled(1, false);
        $this->container['veilState']->forget();
        $this->assertFalse($this->post(['veil_masked' => '1'])->isRefusedSave());
    }

    public function testReturnPathIsSameSiteOnly(): void
    {
        $guard = $this->post([], '', ['HTTP_REFERER' => 'https://kb.example/board/3?x=1']);
        $this->assertSame('/board/3?x=1', $guard->returnPath());

        foreach (['https://evil.example/board/3', '//evil.example/x', 'javascript:alert(1)', ''] as $referer) {
            $guard = $this->post([], '', ['HTTP_REFERER' => $referer]);
            $this->assertStringContainsString('DashboardController', $guard->returnPath(), $referer);
        }
    }

    public function testARefusedSaveNeverReachesTheControllerAndWritesNothing(): void
    {
        $task = $this->openTask;
        $this->route('TaskModificationController');
        $this->post(['veil_masked' => '1', 'title' => '████', 'id' => (string) $task], '', ['HTTP_REFERER' => 'https://kb.example/task/' . $task]);
        $response = $this->createMock(\Kanboard\Core\Http\Response::class);
        $response->expects($this->once())->method('redirect')->with('/task/' . $task);
        unset($this->container['response']);
        $this->container['response'] = $response;
        $level = ob_get_level();

        $this->bootstrap();

        $this->assertSame($level, ob_get_level(), 'no buffer for a refused save');
        $this->assertSame('a', $this->container['taskFinderModel']->getById($task)['title']);
        $this->assertArrayHasKey('failure', session_get('flash'));
    }

    public function testARefusedAjaxSaveGets403Json(): void
    {
        $this->route('TaskAjaxController');
        $this->post(['title' => '████'], '', ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $response = $this->createMock(\Kanboard\Core\Http\Response::class);
        $response->expects($this->once())->method('json')->with($this->arrayHasKey('error'), 403);
        unset($this->container['response']);
        $this->container['response'] = $response;

        $this->bootstrap();
    }
}
