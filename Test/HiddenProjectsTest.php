<?php

namespace Kanboard\Plugin\Veil\Test;

use Kanboard\Core\Security\Role;

class HiddenProjectsTest extends VeilHarness
{
    private int $member;
    private int $other;
    private int $open;
    private int $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $users = $this->container['userModel'];
        $this->member = $users->create(['username' => 'member', 'name' => 'Member']);
        $this->other = $users->create(['username' => 'other', 'name' => 'Other']);
        $projects = $this->container['projectModel'];
        $this->open = $projects->create(['name' => 'Open project'], $this->member, true);
        $this->secret = $projects->create(['name' => 'Secret project'], $this->member, true);
        foreach ([$this->open, $this->secret] as $p) {
            $this->container['projectUserRoleModel']->addUser($p, $this->other, Role::PROJECT_MEMBER);
            $this->container['taskCreationModel']->create(['project_id' => $p, 'title' => "Task in $p", 'owner_id' => $this->member]);
            $this->container['taskCreationModel']->create(['project_id' => $p, 'title' => "Admin task in $p", 'owner_id' => 1]);
        }
        $this->route('DashboardController');
        $this->boot();
    }

    private function activate(int $userId): void
    {
        $this->enable($userId, ['hidden' => [$this->secret]]);
        $this->signIn($userId);
        $level = ob_get_level();
        $this->bootstrap();
        $this->endBuffers($level);
    }

    public function testListMethodsDropTheCurrentUsersHiddenProjects(): void
    {
        $this->activate($this->member);

        $this->assertSame([$this->open], array_keys($this->container['projectUserRoleModel']->getActiveProjectsByUser($this->member)));
        $this->assertSame([$this->open], array_keys($this->container['projectUserRoleModel']->getProjectsByUser($this->member)));
        $this->assertSame([$this->open], $this->container['projectPermissionModel']->getActiveProjectIds($this->member));
        $this->assertSame([$this->open], $this->container['projectPermissionModel']->getProjectIds($this->member));
        $this->assertCount(2, $this->container['projectPermissionModel']->getProjectIds($this->other), 'another user is not filtered');
    }

    public function testAuthorizationIsUntouched(): void
    {
        $this->activate($this->member);

        $this->assertTrue($this->container['projectPermissionModel']->isUserAllowed($this->secret, $this->member));
        $this->assertSame(Role::PROJECT_MANAGER, $this->container['projectUserRoleModel']->getUserRole($this->secret, $this->member));
    }

    public function testPrivacyOffChangesNothing(): void
    {
        $this->container['veilSettings']->save($this->member, ['enabled' => false, 'hidden' => [$this->secret]]);
        $this->signIn($this->member);
        $this->bootstrap();

        $this->assertCount(2, $this->container['projectPermissionModel']->getProjectIds($this->member));
        $this->assertSame(\Kanboard\Model\ProjectUserRoleModel::class, get_class($this->container['projectUserRoleModel']));
    }

    public function testDashboardTasksAndProjectsOfARegularUser(): void
    {
        $this->activate($this->member);

        $tasks = $this->container['taskPagination']->getDashboardPaginator($this->member, 'show', 50);
        $this->assertSame(1, $tasks->getTotal());
        $this->assertSame($this->open, (int) $tasks->getCollection()[0]['project_id']);
        $projects = $this->container['projectPagination']->getDashboardPaginator($this->member, 'show', 50);
        $this->assertSame(1, $projects->getTotal());
        $subtasks = $this->container['subtaskPagination']->getDashboardPaginator($this->member);
        $this->assertSame(1, $subtasks->getTotal(), "two without the filter");
    }

    public function testAdminListsAndDashboardAreFiltered(): void
    {
        $this->activate(1);

        $this->assertNotContains($this->secret, $this->container['projectModel']->getAllIds());
        $this->assertContains($this->open, $this->container['projectModel']->getAllIds());
        $tasks = $this->container['taskPagination']->getDashboardPaginator(1, 'show', 50);
        $this->assertSame(1, $tasks->getTotal());
        $this->assertSame($this->open, (int) $tasks->getCollection()[0]['project_id']);
    }

    public function testAgentChatsProjectModelKeepsItsBehaviour(): void
    {
        if (!class_exists(\Kanboard\Plugin\AgentChat\Model\ProjectModelWithChatFiles::class)) {
            $this->markTestSkipped('AgentChat not in the plugins dir');
        }
        unset($this->container['projectModel']);
        $this->container['projectModel'] = static fn ($c) => new \Kanboard\Plugin\AgentChat\Model\ProjectModelWithChatFiles($c);
        $this->activate(1);

        $this->assertInstanceOf(\Kanboard\Plugin\AgentChat\Model\ProjectModelWithChatFiles::class, $this->container['projectModel']);
        $this->assertNotContains($this->secret, $this->container['projectModel']->getAllIds());
    }

    public function testAnUnknownProjectModelIsLeftAloneAndLogged(): void
    {
        unset($this->container['projectModel']);
        $this->container['projectModel'] = static fn ($c) => new class($c) extends \Kanboard\Model\ProjectModel {
        };
        $this->activate(1);

        $this->assertContains($this->secret, $this->container['projectModel']->getAllIds());
    }
}
