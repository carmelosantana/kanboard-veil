<?php

namespace Kanboard\Plugin\Veil\Test;

require_once 'tests/units/Base.php';

use Kanboard\Model\UserMetadataModel;
use Kanboard\Plugin\Veil\Model\VeilSettings;
use KanboardTests\units\Base;
use PHPUnit\Framework\Attributes\DataProvider;

class VeilSettingsTest extends Base
{
    private function settings(): VeilSettings
    {
        return new VeilSettings($this->container);
    }

    private function project(string $name, int $userId): int
    {
        $id = $this->container['projectModel']->create(['name' => $name], $userId, true);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    public function testDefaultsForANewUser(): void
    {
        $this->assertSame([
            'enabled' => false,
            'style' => 'blocks',
            'categories' => ['people', 'projects', 'contact', 'words'],
            'words' => [],
            'hidden' => [],
            'avatars' => true,
        ], $this->settings()->get(1));
    }

    public function testEveryModeChangeGetsANewerRevisionThanTheLast(): void
    {
        $settings = $this->settings();
        [$values, $first] = $settings->snapshot(1);
        $this->assertSame(0, $first, 'nothing saved yet');
        $this->assertSame($settings->get(1), $values);

        $settings->setEnabled(1, true);
        [$values, $second] = $settings->snapshot(1);
        $this->assertTrue($values['enabled']);
        $settings->setEnabled(1, false);
        $third = $settings->snapshot(1)[1];
        $settings->save(1, ['enabled' => true]);
        $fourth = $settings->snapshot(1)[1];

        $this->assertTrue($first < $second && $second < $third && $third < $fourth, "$first $second $third $fourth");
        $this->assertLessThan(2 ** 53, $fourth, 'JavaScript must read it exactly');

        $this->container['userMetadataModel']->save(1, ['veil_revision' => (string) ($fourth + 10 ** 12)]);
        $settings->setEnabled(1, false);
        $this->assertSame($fourth + 10 ** 12 + 1, $settings->snapshot(1)[1], 'a clock set back never lowers it');
    }

    public function testTheRevisionIsReadUnderTheLockThatTheSaveCommits(): void
    {
        $model = new class ($this->container) extends UserMetadataModel {
            public array $reads = [];

            public function getAll($entity_id)
            {
                $this->reads[] = $this->db->getConnection()->inTransaction();

                return parent::getAll($entity_id);
            }
        };
        unset($this->container['userMetadataModel']);
        $this->container['userMetadataModel'] = $model;

        $this->settings()->setEnabled(1, true);
        $this->assertTrue(end($model->reads));
        $this->settings()->save(1, ['style' => 'first']);
        $this->assertSame([true, true], array_slice($model->reads, -2), 'unchanged fields are read again under the lock');
        $this->assertFalse($this->container['db']->getConnection()->inTransaction(), 'and the lock is released');
        $this->assertTrue($this->settings()->get(1)['enabled']);

        $this->assertNotSame([], $this->settings()->save(2, ['style' => 'nope']));
        $this->assertSame([], $model->getAll(2), 'a refused save writes nothing');
    }

    public function testRoundTripOfEveryKey(): void
    {
        $p = $this->project('Falcon', 1);
        $errors = $this->settings()->save(1, [
            'enabled' => true,
            'style' => 'first',
            'categories' => ['money', 'titles', 'descriptions'],
            'words' => ['Northwind', 'Project Falcon'],
            'hidden' => [$p],
            'avatars' => false,
        ]);

        $this->assertSame([], $errors);
        $this->assertSame([
            'enabled' => true,
            'style' => 'first',
            'categories' => ['money', 'descriptions', 'titles'],
            'words' => ['Northwind', 'Project Falcon'],
            'hidden' => [$p],
            'avatars' => false,
        ], $this->settings()->get(1), 'categories come back in canonical order');
        foreach ($this->container['userMetadataModel']->getAll(1) as $key => $value) {
            $this->assertLessThanOrEqual(255, strlen((string) $value), $key);
        }
    }

    public function testInvalidStoredValuesReadAsDefaults(): void
    {
        $this->container['userMetadataModel']->save(1, [
            'veil_enabled' => 'yes',
            'veil_style' => 'neon',
            'veil_categories' => 'people,unknown',
            'veil_words' => '{not json',
            'veil_hidden' => 'a,b',
            'veil_avatars' => '7',
        ]);

        $got = $this->settings()->get(1);
        $this->assertFalse($got['enabled']);
        $this->assertSame('blocks', $got['style']);
        $this->assertSame(['people'], $got['categories']);
        $this->assertSame([], $got['words']);
        $this->assertSame([], $got['hidden']);
        $this->assertTrue($got['avatars']);
    }

    public static function refused(): array
    {
        return [
            'unknown style'        => [['style' => 'neon'], 'style'],
            'unknown category'     => [['categories' => ['people', 'secrets']], 'categories'],
            '21 words'             => [['words' => array_map(fn ($i) => "word$i", range(1, 21))], 'words'],
            '65-character word'    => [['words' => [str_repeat('x', 65)]], 'words'],
            '2-character word'     => [['words' => ['ab']], 'words'],
            'words over 255 bytes' => [['words' => array_map(fn ($i) => str_repeat('é', 30) . $i, range(1, 5))], 'words'],
            'non-string word'      => [['words' => [['x']]], 'words'],
        ];
    }

    #[DataProvider('refused')]
    public function testLimitsAreRefusedWithAFieldErrorAndNoWrite(array $input, string $field): void
    {
        $errors = $this->settings()->save(1, $input + ['enabled' => true]);

        $this->assertArrayHasKey($field, $errors);
        $this->assertSame([], $this->container['userMetadataModel']->getAll(1));
    }

    public function testHiddenIdsOverTheLimitAreRefused(): void
    {
        $ids = [];
        for ($i = 0; $i < 60; $i++) {
            $this->container['db']->table('projects')->insert(['id' => 100000 + $i, 'name' => "P$i"]);
            $ids[] = 100000 + $i;
        }
        // User 1 is an admin, so every project can be hidden; 60 six-digit ids and commas exceed 255 characters.
        $errors = $this->settings()->save(1, ['hidden' => $ids]);

        $this->assertArrayHasKey('hidden', $errors);
        $this->assertSame([], $this->container['userMetadataModel']->getAll(1));
    }

    public function testHiddenIdsTheUserCannotAccessAreDropped(): void
    {
        $user = $this->container['userModel']->create(['username' => 'member']);
        $other = $this->container['userModel']->create(['username' => 'other']);
        $mine = $this->project('Mine', $user);
        $theirs = $this->project('Theirs', $other);
        $mine2 = $this->project('Mine too', $user);

        $this->assertSame([], $this->settings()->save($user, ['hidden' => [$mine, $theirs, 999, '3; DROP', $mine2, $mine]]));
        $this->assertSame([$mine, $mine2], $this->settings()->get($user)['hidden']);
    }

    public function testTwoUsersAreIndependent(): void
    {
        $other = $this->container['userModel']->create(['username' => 'other']);
        $this->settings()->save(1, ['enabled' => true, 'style' => 'ascii']);

        $this->assertFalse($this->settings()->get($other)['enabled']);
        $this->assertSame('blocks', $this->settings()->get($other)['style']);
        $this->assertTrue($this->settings()->get(1)['enabled']);
    }

    public function testSetEnabledWritesOnlyTheFlagAndItsRevision(): void
    {
        $this->settings()->setEnabled(1, true);

        $this->assertTrue($this->settings()->get(1)['enabled']);
        $stored = $this->container['userMetadataModel']->getAll(1);
        $this->assertSame('1', $stored['veil_enabled']);
        $this->assertEqualsCanonicalizing(['veil_enabled', 'veil_revision'], array_keys($stored));
    }
}
