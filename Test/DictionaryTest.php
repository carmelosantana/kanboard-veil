<?php

namespace Kanboard\Plugin\Veil\Test;

require_once 'tests/units/Base.php';

use Kanboard\Plugin\Veil\Model\Dictionary;
use Kanboard\Plugin\Veil\Model\VeilSettings;
use KanboardTests\units\Base;

class DictionaryTest extends Base
{
    private int $user;
    private int $mine;
    private int $theirs;
    private int $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $users = $this->container['userModel'];
        $this->user = $users->create(['username' => 'dana', 'name' => 'Dana Whitlock', 'email' => 'dana.whitlock@example.com']);
        $other = $users->create(['username' => 'moyelaran', 'name' => 'Marcus Oyelaran', 'email' => 'marcus.o@example.net']);
        $projects = $this->container['projectModel'];
        $this->mine = $projects->create(['name' => 'Northwind onboarding'], $this->user, true);
        $this->secret = $projects->create(['name' => 'Acquisition Falcon'], $this->user, true);
        $this->theirs = $projects->create(['name' => 'Someone Else Project'], $other, true);
        $tasks = $this->container['taskCreationModel'];
        $tasks->create(['project_id' => $this->mine, 'title' => 'Provision SSO tenant']);
        $closed = $tasks->create(['project_id' => $this->mine, 'title' => 'Old closed thing']);
        $this->container['taskStatusModel']->close($closed);
        $tasks->create(['project_id' => $this->secret, 'title' => 'Draft term sheet']);
        $tasks->create(['project_id' => $this->theirs, 'title' => 'Their private task']);
    }

    private function terms(array $settings): array
    {
        $base = (new VeilSettings($this->container))->get($this->user);

        return (new Dictionary($this->container))->terms($this->user, array_replace($base, $settings));
    }

    public function testPeopleAreEveryUsersNameUsernameEmailAndNameParts(): void
    {
        $terms = $this->terms(['categories' => ['people']]);

        foreach (['Dana Whitlock', 'dana', 'dana.whitlock@example.com', 'Marcus Oyelaran', 'moyelaran',
            'marcus.o@example.net', 'Dana', 'Whitlock', 'Marcus', 'Oyelaran'] as $term) {
            $this->assertContains($term, $terms);
        }
        $this->assertNotContains('Northwind onboarding', $terms);
    }

    public function testUsernamesAndNamePartsThatAreKanboardIdentifiersAreNotTerms(): void
    {
        // A username "admin" would mask the option value app-admin and lock every comment form; a surname "Brown"
        // would mask the colour value brown and lock every new-task form. The full name and email still match.
        $this->container['userModel']->update(['id' => 1, 'name' => 'Charlie Brown', 'email' => 'charlie@example.test']);
        $this->container['userModel']->create(['username' => 'viewer', 'name' => 'Project Member']);

        $terms = $this->terms(['categories' => ['people']]);

        foreach (['admin', 'Brown', 'viewer', 'Project', 'Member'] as $term) {
            $this->assertNotContains($term, $terms);
        }
        foreach (['Charlie Brown', 'Charlie', 'charlie@example.test', 'Project Member'] as $term) {
            $this->assertContains($term, $terms);
        }
    }

    public function testProjectsAreOnlyThoseTheUserCanAccess(): void
    {
        $terms = $this->terms(['categories' => ['projects']]);

        $this->assertContains('Northwind onboarding', $terms);
        $this->assertContains('Acquisition Falcon', $terms);
        $this->assertNotContains('Someone Else Project', $terms);
        $this->assertNotContains('Dana Whitlock', $terms);
    }

    public function testHiddenProjectsAndTheirTaskTitlesAreAlwaysTerms(): void
    {
        $terms = $this->terms(['categories' => [], 'hidden' => [$this->secret]]);

        $this->assertSame(['Acquisition Falcon', 'Draft term sheet'], $terms);
    }

    public function testTitlesAreOpenTasksOfAccessibleProjects(): void
    {
        $terms = $this->terms(['categories' => ['titles']]);

        $this->assertContains('Provision SSO tenant', $terms);
        $this->assertContains('Draft term sheet', $terms);
        $this->assertNotContains('Old closed thing', $terms);
        $this->assertNotContains('Their private task', $terms);
    }

    public function testTitlesAreCapped(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->container['taskCreationModel']->create(['project_id' => $this->mine, 'title' => "Bulk task $i"]);
        }
        $dictionary = new Dictionary($this->container, titleCap: 5);
        $settings = array_replace((new VeilSettings($this->container))->get($this->user), ['categories' => ['titles']]);

        $this->assertCount(5, $dictionary->terms($this->user, $settings));
    }

    public function testCustomWordsAndCategoriesOff(): void
    {
        $this->assertSame(['Northwind', 'Project Falcon'],
            $this->terms(['categories' => ['words'], 'words' => ['Northwind', 'Project Falcon']]));
        $this->assertSame([], $this->terms(['categories' => [], 'words' => ['Northwind']]));
    }

    public function testMatcherCarriesPatternCategories(): void
    {
        $settings = array_replace((new VeilSettings($this->container))->get($this->user), ['categories' => ['contact']]);
        $matcher = (new Dictionary($this->container))->matcher($this->user, $settings);

        $this->assertSame([[5, 22]], $matcher->ranges('call +1 (555) 013-4477'));
        $settings['categories'] = [];
        $this->assertTrue((new Dictionary($this->container))->matcher($this->user, $settings)->isEmpty());
    }
}
