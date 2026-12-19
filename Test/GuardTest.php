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
}
