<?php

namespace Kanboard\Plugin\Veil\Test;

require_once __DIR__ . '/VeilHarness.php';

use JsonRPC\Exception\AccessDeniedException;
use JsonRPC\ProcedureHandler;
use JsonRPC\Server;
use Kanboard\Core\Security\Role;
use Kanboard\Plugin\Veil\Api\VeilProcedure;
use Kanboard\Plugin\Veil\Plugin;

/** getMyVeilSettings and saveMyVeilSettings: the caller's own settings over JSON-RPC (spec F8; plan Task 11). */
class VeilProcedureTest extends VeilHarness
{
    private int $user;
    private int $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boot();
        $this->user = $this->container['userModel']->create(['username' => 'agent-owner', 'role' => Role::APP_USER]);
        $this->project = $this->container['projectModel']->create(['name' => 'Garden']);
        $this->container['projectUserRoleModel']->addUser($this->project, $this->user, Role::PROJECT_MEMBER);
    }

    public function testRegistersBothProceduresWhenTheApiExists(): void
    {
        $handler = new class extends ProcedureHandler {
            public function names(): array
            {
                return array_keys($this->callbacks);
            }
        };
        $this->container['api'] = new Server(procedureHandler: $handler);
        $this->boot();

        $this->assertSame(['getMyVeilSettings', 'saveMyVeilSettings'], $handler->names());
    }

    public function testGetReturnsTheCallersSettingsWithTheDocumentedKeys(): void
    {
        $this->container['veilSettings']->save($this->user, ['words' => ['Zephyr Ltd'], 'hidden' => [$this->project]]);
        $other = $this->container['userModel']->create(['username' => 'neighbour']);
        $this->container['veilSettings']->save($other, ['words' => ['Neighbour Secret']]);
        $this->authenticate($this->user, 'agent-owner');

        $settings = $this->procedure()->getMyVeilSettings();

        $this->assertSame(['enabled', 'style', 'categories', 'words', 'hidden', 'avatars'], array_keys($settings));
        $this->assertSame(['Zephyr Ltd'], $settings['words']);
        $this->assertSame([$this->project], $settings['hidden']);
    }

    public function testSaveAppliesAPartialUpdate(): void
    {
        $this->container['veilSettings']->save($this->user, ['words' => ['Zephyr Ltd']]);
        $this->authenticate($this->user, 'agent-owner');

        $this->assertTrue($this->procedure()->saveMyVeilSettings(enabled: true, style: 'ascii'));

        $settings = $this->container['veilSettings']->get($this->user);
        $this->assertTrue($settings['enabled']);
        $this->assertSame('ascii', $settings['style']);
        $this->assertSame(['Zephyr Ltd'], $settings['words']);
    }

    public function testSaveDropsProjectsTheCallerCannotSee(): void
    {
        $foreign = $this->container['projectModel']->create(['name' => 'Elsewhere']);
        $this->authenticate($this->user, 'agent-owner');

        $this->assertTrue($this->procedure()->saveMyVeilSettings(hidden: [$this->project, $foreign]));

        $this->assertSame([$this->project], $this->container['veilSettings']->get($this->user)['hidden']);
    }

    public function testInvalidInputReturnsFalseAndWritesNothing(): void
    {
        $this->authenticate($this->user, 'agent-owner');

        $this->assertFalse($this->procedure()->saveMyVeilSettings(enabled: true, style: 'sparkles'));
        $this->assertFalse($this->procedure()->saveMyVeilSettings(words: ['ok']));
        $this->assertFalse($this->procedure()->saveMyVeilSettings(categories: 'people'));

        $this->assertFalse($this->container['userMetadataModel']->exists($this->user, 'veil_enabled'));
    }

    public function testSaveWithNothingToChangeReturnsFalse(): void
    {
        $this->authenticate($this->user, 'agent-owner');

        $this->assertFalse($this->procedure()->saveMyVeilSettings());
    }

    public function testTheApplicationTokenIsRefusedEvenWithASession(): void
    {
        $this->authenticate($this->user, 'jsonrpc');

        $this->assertDenied(fn () => $this->procedure()->getMyVeilSettings());
        $this->assertDenied(fn () => $this->procedure()->saveMyVeilSettings(enabled: true));
        $this->assertFalse($this->container['userMetadataModel']->exists($this->user, 'veil_enabled'));
    }

    public function testACallerWhoseApiNameDiffersFromTheSessionIsRefused(): void
    {
        $this->authenticate($this->user, 'someone-else');

        $this->assertDenied(fn () => $this->procedure()->getMyVeilSettings());
    }

    public function testNoSessionUserIsRefused(): void
    {
        $this->authenticate(0, 'agent-owner');

        $this->assertDenied(fn () => $this->procedure()->getMyVeilSettings());
    }

    public function testNeitherProcedureTakesAUserId(): void
    {
        foreach (['getMyVeilSettings', 'saveMyVeilSettings'] as $method) {
            $names = array_map(static fn ($p) => $p->getName(), (new \ReflectionMethod(VeilProcedure::class, $method))->getParameters());
            $this->assertNotContains('user_id', $names, $method);
            $this->assertNotContains('userId', $names, $method);
        }
    }

    public function testTheReadmeDocumentsBothMethods(): void
    {
        $readme = (string) file_get_contents(__DIR__ . '/../README.md');
        $section = substr($readme, (int) strpos($readme, '## Data for agents'));

        $this->assertStringContainsString('## Data for agents', $readme);
        $this->assertMatchesRegularExpression('~^\| `getMyVeilSettings` ~m', $section);
        $this->assertMatchesRegularExpression('~^\| `saveMyVeilSettings` ~m', $section);
    }

    private function procedure(): VeilProcedure
    {
        return new VeilProcedure($this->container);
    }

    private function authenticate(int $userId, string $apiName): void
    {
        $_SESSION['user'] = $userId > 0
            ? ['id' => $userId, 'role' => Role::APP_USER, 'username' => $this->container['userModel']->getById($userId)['username']]
            : [];
        $api = $this->createStub(Server::class);
        $api->method('getUsername')->willReturn($apiName);
        unset($this->container['api']);
        $this->container['api'] = $api;
    }

    private function assertDenied(callable $call): void
    {
        try {
            $call();
            $this->fail('Expected AccessDeniedException');
        } catch (AccessDeniedException) {
            $this->addToAssertionCount(1);
        }
    }
}
