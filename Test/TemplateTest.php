<?php

namespace Kanboard\Plugin\Veil\Test;

require_once __DIR__ . '/VeilHarness.php';

use DOMDocument;
use DOMXPath;
use Kanboard\Core\Security\Role;
use Kanboard\Plugin\Veil\Core\Masker;
use Kanboard\Plugin\Harbor\Plugin as HarborPlugin;
use Kanboard\Plugin\Veil\Plugin;

/** Sidebar link, dropdown fallback and settings form markup (spec F2, F3; plan Task 9). */
class TemplateTest extends VeilHarness
{
    private int $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boot();
        $this->user = $this->container['userModel']->create(['username' => 'streamer', 'role' => Role::APP_USER]);
        $this->signIn($this->user);
    }

    public function testTheUserSidebarLinksToPrivacyOnlyOnYourOwnProfile(): void
    {
        $hook = $this->container['helper']->hook;
        $own = $hook->render('template:user:sidebar:actions', ['user' => $this->container['userModel']->getById($this->user)]);
        $other = $hook->render('template:user:sidebar:actions', ['user' => $this->container['userModel']->getById(1)]);

        $this->assertStringContainsString('>Privacy</a>', $own);
        $this->assertStringContainsString('VeilController', $own);
        $this->assertStringNotContainsString('Privacy', $other);
    }

    public function testTheTabCurtainCarriesTheUserAndTheRevisionOfThisPagesMode(): void
    {
        $this->container['veilSettings']->setEnabled($this->user, true);
        $revision = $this->container['veilSettings']->snapshot($this->user)[1];
        $html = $this->render('Veil:tabs', []);

        $this->assertStringContainsString('data-veil-user="' . $this->user . '"', $html);
        $this->assertStringContainsString('data-veil-revision="' . $revision . '"', $html);

        $this->assertStringContainsString($html, $this->container['helper']->hook->render('template:layout:head'),
            'the head is the one part that core also renders for public boards and tasks');

        $this->container['veilSettings']->setEnabled($this->user, false);
        $this->assertStringContainsString('data-veil-revision="' . $revision . '"', $this->render('Veil:tabs', []),
            'the revision belongs to the mode this request was served with');
    }

    public function testTheDropdownFallbackIsATokenLinkBackToThisPage(): void
    {
        $_SERVER['REQUEST_URI'] = '/?controller=BoardViewController&action=show&project_id=4';
        $html = $this->render('Veil:header/dropdown', ['menu_rows' => false]);

        $this->assertStringNotContainsString('<form', $html);
        $this->assertMatchesRegularExpression('~<a href="[^"]*action=toggle[^"]*mode=on[^"]*"~', $html);
        $this->assertMatchesRegularExpression('~href="[^"]*csrf_token=[0-9a-f]{20,}~', $html);
        $this->assertStringContainsString('return_to=' . rawurlencode('/?controller=BoardViewController&action=show&project_id=4'), $html);
        $this->assertStringContainsString('Privacy: off', $html);
    }

    public function testTheDropdownFallbackOffersOffWhilePrivacyIsOn(): void
    {
        $this->enable($this->user);
        $this->container['veilState']->forget();

        $html = $this->render('Veil:header/dropdown', ['menu_rows' => false]);

        $this->assertMatchesRegularExpression('~href="[^"]*mode=off~', $html);
        $this->assertStringContainsString('Privacy: on', $html);
    }

    public function testTheDropdownFallbackIsEmptyWhenHarborDrawsTheRow(): void
    {
        $this->assertSame('', trim($this->render('Veil:header/dropdown', ['menu_rows' => true])));
    }

    public function testTheDropdownHookShowsTheFallbackOnlyWithoutHarborsRowsHook(): void
    {
        $html = $this->container['helper']->hook->render('template:header:dropdown');

        $this->assertSame(!Plugin::harborDrawsMenuRow(), str_contains($html, 'Privacy:'));
    }

    public function testHarborsUserMenuDrawsThePrivacyRow(): void
    {
        if (!class_exists(HarborPlugin::class)) {
            $this->markTestSkipped('Harbor is not installed beside Veil.');
        }
        if (!Plugin::harborDrawsMenuRow()) {
            $this->assertStringContainsString('Privacy: off', $this->container['helper']->hook->render('template:header:dropdown'));
            return;
        }
        (new HarborPlugin($this->container))->initialize();
        $this->enable($this->user);
        $this->container['veilState']->forget();

        $html = $this->render('Harbor:header/user_menu', ['extras' => $this->container['helper']->hook->render('template:header:dropdown')]);

        $this->assertStringContainsString('role="group" aria-label="Privacy"', $html);
        $this->assertMatchesRegularExpression('~action=toggle&amp;plugin=Veil&amp;mode=on"\s+aria-pressed="true"~', $html);
        $this->assertMatchesRegularExpression('~action=toggle&amp;plugin=Veil&amp;mode=off"\s+aria-pressed="false"~', $html);
        $this->assertStringNotContainsString('Privacy: on', $html);
    }

    public function testThePrivacyRowIsOnlyOfferedToASignedInUser(): void
    {
        session_remove('user');

        $rows = [];
        foreach ($this->container['hook']->getListeners('harbor:user-menu:rows') as $listener) {
            $rows[] = $listener();
        }

        $this->assertSame([null], $rows);
    }

    public function testEverySettingsControlHasALabel(): void
    {
        $this->container['projectUserRoleModel']->addUser(
            $this->container['projectModel']->create(['name' => 'Garden']),
            $this->user,
            Role::PROJECT_MEMBER
        );
        $xpath = $this->xpath($this->settingsPage());

        $controls = $xpath->query('//form//input[not(@type="hidden")] | //form//textarea | //form//select');
        $this->assertGreaterThan(10, $controls->length);
        foreach ($controls as $control) {
            $id = $control->getAttribute('id');
            $labelled = ($id !== '' && $xpath->query('//label[@for="' . $id . '"]')->length === 1)
                || $xpath->query('ancestor::label', $control)->length === 1;
            $this->assertTrue($labelled, 'Unlabelled control: ' . $control->getAttribute('name'));
        }
    }

    public function testTheStyleChoiceShowsAPreviewOfEachMask(): void
    {
        $html = $this->settingsPage();

        foreach (Masker::STYLES as $style) {
            $this->assertMatchesRegularExpression('~<input[^>]+name="style"[^>]+value="' . $style . '"~', $html);
            $this->assertStringContainsString('veil-mask veil-' . $style, $html);
        }
    }

    public function testCheckboxesPostAnExplicitOffValue(): void
    {
        $xpath = $this->xpath($this->settingsPage());

        foreach (['enabled', 'avatars'] as $name) {
            $this->assertSame(1, $xpath->query('//input[@type="hidden"][@name="' . $name . '"][@value="0"]')->length, $name);
        }
        $this->assertSame(1, $xpath->query('//input[@type="hidden"][@name="categories[]"][@value=""]')->length);
    }

    public function testTheSettingsPageWarnsWhenMarkdownCannotBeZoned(): void
    {
        $this->assertStringNotContainsString('veil-warning', $this->settingsPage());

        $this->container['veilState']->zonesUnavailable = true;

        $this->assertStringContainsString('veil-warning', $this->settingsPage());
    }

    public function testTheStylesheetStylesEveryMaskAndTheLockedForm(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../Assets/css/veil.css');

        foreach (Masker::STYLES as $style) {
            $this->assertStringContainsString('.veil-' . $style, $css);
        }
        $this->assertStringContainsString('[data-veil-locked]', $css);
        $this->assertStringContainsString('html[data-veil-avatars]', $css);
        $this->assertStringContainsString('html.theme-light', $css);
    }

    private function settingsPage(): string
    {
        $settings = $this->container['veilSettings']->get($this->user);

        return $this->render('Veil:settings/show', [
            'user' => $this->container['userModel']->getById($this->user),
            'values' => $settings,
            'settings' => $settings,
            'errors' => [],
            'projects' => $this->container['veilSettings']->accessibleProjects($this->user),
            'new_words' => '',
        ]);
    }

    private function render(string $template, array $params = []): string
    {
        return $this->container['template']->render($template, $params);
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        libxml_clear_errors();

        return new DOMXPath($dom);
    }
}
