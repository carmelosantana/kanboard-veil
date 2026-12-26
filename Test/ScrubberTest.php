<?php

namespace Kanboard\Plugin\Veil\Test;

require_once 'tests/units/Base.php';

use Kanboard\Plugin\Veil\Core\Masker;
use Kanboard\Plugin\Veil\Core\Matcher;
use Kanboard\Plugin\Veil\Core\Scrubber;
use KanboardTests\units\Base;
use PHPUnit\Framework\Attributes\DataProvider;

class ScrubberTest extends Base
{
    private const TERMS = ['Dana Whitlock', 'Dana', 'Whitlock', 'Tomás Ferreira', 'Northwind onboarding', 'Northwind'];

    private function scrubber(string $style = 'blocks', bool $descriptions = false, array $root = []): Scrubber
    {
        return new Scrubber(new Matcher(self::TERMS, contact: true), $style, $descriptions, $root);
    }

    private function assertNoTerm(string $out): void
    {
        $decoded = html_entity_decode($out, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded .= json_decode('"' . str_replace('"', '', $decoded) . '"') ?? '';
        foreach (['Dana', 'Whitlock', 'Tomás', 'Tom\u00e1s', 'Ferreira', 'Northwind', 'dana@example.com'] as $term) {
            $this->assertStringNotContainsStringIgnoringCase($term, $out);
            $this->assertStringNotContainsStringIgnoringCase($term, $decoded);
        }
    }

    public static function styles(): array
    {
        return array_map(fn ($s) => [$s], Masker::STYLES);
    }

    #[DataProvider('styles')]
    public function testTextNodesGetStyledMasksInEveryStyle(string $style): void
    {
        $out = $this->scrubber($style)->html('<p>Assigned to Dana Whitlock for Northwind onboarding.</p>');

        $this->assertNoTerm($out);
        $this->assertStringStartsWith('<p>Assigned to <span class="veil-mask veil-' . $style . '"', $out);
        $this->assertSame(2, substr_count($out, 'class="veil-mask'));
    }

    public function testPlainContextsGetGlyphsNotMarkup(): void
    {
        $html = '<title>Northwind onboarding &gt; Board</title>'
            . '<select name="owner_id"><option value="3">Dana Whitlock</option><option value="4">Nobody</option></select>'
            . '<svg><text x="1">Dana Whitlock</text></svg>';
        $out = $this->scrubber()->html($html);

        $this->assertNoTerm($out);
        $this->assertStringContainsString('<title>█████████ ██████████ &gt; Board</title>', $out);
        $this->assertStringContainsString('<option value="3">████ ████████</option>', $out);
        $this->assertStringContainsString('<text x="1">████ ████████</text>', $out);
        $this->assertStringNotContainsString('veil-mask', $out);
    }

    public function testListedAttributesAreMaskedOthersUntouched(): void
    {
        $html = '<a href="?search=Dana" class="Dana" id="Dana" title="Dana Whitlock" aria-label="Open Dana Whitlock">x</a>'
            . '<img alt="Dana Whitlock" src="/a/Dana.png"><input name="Dana" placeholder="Dana" value="Dana Whitlock">'
            . '<optgroup label="Northwind"></optgroup><meta content="Northwind"><div data-name="Dana Whitlock"></div>';
        $out = $this->scrubber()->html($html);

        foreach (['title="████ ████████"', 'aria-label="Open ████ ████████"', 'alt="████ ████████"', 'placeholder="████"',
            'value="████ ████████"', 'label="█████████"', 'content="█████████"', 'data-name="████ ████████"',
            'href="?search=Dana"', 'class="Dana"', 'id="Dana"', 'name="Dana"', 'src="/a/Dana.png"'] as $expected) {
            $this->assertStringContainsString($expected, $out);
        }
    }

    public function testVeilsOwnTabIdentifiersAreNeverMasked(): void
    {
        $html = '<dialog data-veil-user="123" data-veil-revision="4155550134123456" data-other="Dana"></dialog>';
        $matcher = new Matcher(['123', '4155550134123456', 'Dana']);
        $out = (new Scrubber($matcher, 'blocks', false, [], 'hidden', ''))->html($html);

        $this->assertStringContainsString('data-veil-user="123"', $out);
        $this->assertStringContainsString('data-veil-revision="4155550134123456"', $out);
        $this->assertStringContainsString('data-other="████"', $out);
    }

    public function testExecutableScriptsAndStylesAreUntouched(): void
    {
        $html = '<script>var who = "Dana Whitlock";</script><script type="module">x("Dana")</script><style>.Dana{}</style>';

        $this->assertSame($html, $this->scrubber()->html($html));
    }

    public function testTooltipTemplatesAreScrubbedAsHtml(): void
    {
        $tooltip = $this->container['helper']->app->tooltipMarkdown('Ping **Dana Whitlock** today');
        $out = $this->scrubber()->html($tooltip);

        $this->assertNoTerm($out);
        $this->assertStringContainsString('<script type="text/template"><div class="markdown">', $out);
        $this->assertStringContainsString('<strong><span class="veil-mask veil-blocks"', $out);
    }

    public function testEditorTemplateIsMaskedAndLocksItsForm(): void
    {
        $editor = $this->container['helper']->form->textEditor('description', ['description' => "Call Dana Whitlock <b>now</b> & then"]);
        $out = $this->scrubber()->html('<form method="post" action="/save">' . $editor . '<button>Save</button></form>');

        $this->assertNoTerm($out);
        $this->assertStringContainsString('████ ████████ &lt;b&gt;now&lt;/b&gt; &amp; then', $out);
        $this->assertStringContainsString('<form method="post" action="/save" data-veil-locked>', $out);
        $this->assertSame(1, substr_count($out, '<input type="hidden" name="veil_masked" value="1">'));
    }

    public function testCommentsAreScrubbedAndOtherwiseKept(): void
    {
        $out = $this->scrubber()->html('<p>a</p><!-- owner: Dana Whitlock --><!-- build 42 -->');

        $this->assertNoTerm($out);
        $this->assertStringContainsString('<!-- owner: ████ ████████ -->', $out);
        $this->assertStringContainsString('<!-- build 42 -->', $out);
    }

    public function testTheLockedFormCarriesItsNoteForTheStylesheet(): void
    {
        $matcher = new Matcher(['Dana']);
        $out = (new Scrubber($matcher, 'blocks', lockedNote: 'Read-only "now"'))
            ->html('<form method="post"><textarea name="c">Hi Dana</textarea></form>');

        $this->assertStringContainsString('<form method="post" data-veil-locked="Read-only &quot;now&quot;">', $out);
    }

    public function testDescriptionsCategoryMasksTheWholeEditorTemplate(): void
    {
        $editor = $this->container['helper']->form->textEditor('description', ['description' => 'Nothing sensitive here']);
        $out = $this->scrubber(descriptions: true)->html('<form method="POST">' . $editor . '</form>');

        $this->assertStringContainsString('<script type="text/template">███████ █████████ ████</script>', $out);
        $this->assertStringContainsString('data-veil-locked', $out);
    }

    public function testTextareaAndOptionValueLockTheirPostForm(): void
    {
        $out = $this->scrubber()->html(
            '<form method="post"><textarea name="c">Hi Dana</textarea></form>'
            . '<form method="post"><select name="t"><option value="Northwind">x</option></select></form>'
            . '<form method="post"><input name="title" value="Nothing here"><textarea name="d"></textarea></form>'
            . '<form method="get"><input name="search" value="Dana"></form>'
        );

        $this->assertSame(2, substr_count($out, 'data-veil-locked'));
        $this->assertSame(2, substr_count($out, 'name="veil_masked"'));
        $this->assertStringContainsString('<textarea name="c">Hi ████</textarea>', $out);
        $this->assertStringContainsString('<form method="get"><input name="search" value="████"></form>', $out);
    }

    public function testJsonScriptsAndDataParamsStayValidJson(): void
    {
        $component = $this->container['helper']->app->component('select-dropdown-autocomplete', [
            'name' => 'owner_id',
            'items' => ['3' => 'Tomás Ferreira', '4' => "Dana O'Whitlock", '5' => 'Nobody'],
        ]);
        $html = $component . '<script type="application/json">{"who":"Dana Whitlock","n":3,"list":[]}</script>';
        $out = $this->scrubber()->html($html);

        $this->assertNoTerm($out);
        preg_match("/data-params=(['\"])(.*?)\\1/s", $out, $m);
        $params = json_decode(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('█████ ████████', $params['items']['3']);
        $this->assertSame('Nobody', $params['items']['5']);
        $this->assertSame('owner_id', $params['name']);
        preg_match('#<script type="application/json">(.*?)</script>#s', $out, $j);
        $this->assertSame(['who' => '████ ████████', 'n' => 3, 'list' => []], json_decode($j[1], true, 512, JSON_THROW_ON_ERROR));
    }

    public function testMailtoAndTelHrefs(): void
    {
        $out = $this->scrubber()->html('<a href="mailto:dana@example.com">x</a><a href="tel:+15550134477">y</a><a href="/task/1">z</a>');

        $this->assertStringContainsString('href="mailto:████████████████"', $out);
        $this->assertStringContainsString('href="tel:████████████"', $out);
        $this->assertStringContainsString('href="/task/1"', $out);
    }

    public function testEntitiesAreDecodedForMatchingAndReEscaped(): void
    {
        $out = $this->scrubber()->html('<p>Dana&nbsp;Whitlock &amp; Co said &quot;hi&quot; to D&#97;na</p>');

        $this->assertNoTerm($out);
        $this->assertStringContainsString('&amp; Co said &quot;hi&quot; to', $out);
    }

    public function testZonesAreMaskedWholeAndMarkersRemoved(): void
    {
        $out = $this->scrubber()->html('<div><!--veil:zone--><p>Plain <a href="/x" title="tip">words</a> here</p><!--/veil:zone--><p>Visible</p></div>');

        $this->assertStringNotContainsString('veil:zone', $out);
        $this->assertStringNotContainsString('Plain', $out);
        $this->assertStringNotContainsString('words', $out);
        $this->assertStringContainsString('title="███"', $out);
        $this->assertStringContainsString('<p>Visible</p>', $out);
        $this->assertStringContainsString('href="/x"', $out);
    }

    public function testNoscriptIsOrdinaryHtml(): void
    {
        $this->assertNoTerm($this->scrubber()->html('<noscript><p>Dana Whitlock</p></noscript>'));
    }

    public function testMalformedHtmlNeverThrowsAndStillMasks(): void
    {
        foreach (['a < b Dana', '<div title="Dana', 'Dana <', '<<<>>> Dana', '<!-- Dana', '<p>Dana</p></p></div>', "<p>\xE9 Dana</p>"] as $html) {
            $out = $this->scrubber()->html($html);
            $this->assertStringNotContainsString('Dana', $out, $html);
        }
    }

    public function testNoMatchIsByteIdentical(): void
    {
        $html = "<!DOCTYPE html>\n<html lang='en'><head><title>Board &#039;x&#039;</title></head>"
            . "<body class=a><p title='Nobody'>Nothing&nbsp;here &amp; there</p><form method=post><input value=x></form></body></html>";

        $this->assertSame($html, $this->scrubber()->html($html));
    }

    public function testRootAttributesAreAddedToTheHtmlTagOnce(): void
    {
        $out = $this->scrubber(root: ['data-veil' => 'on', 'data-veil-avatars' => null])->html('<!DOCTYPE html><html lang="en"><body><p>x</p></body></html>');

        $this->assertStringContainsString('<html lang="en" data-veil="on" data-veil-avatars>', $out);
        $this->assertSame('<p>x</p>', $this->scrubber(root: ['data-veil' => 'on'])->html('<p>x</p>'));
    }

    public function testJsonModeScrubsStringsAndStaysValid(): void
    {
        $json = json_encode([['id' => 3, 'value' => 'Dana Whitlock', 'html' => '<b>Dana</b> <i title="Whitlock">x</i>'], ['id' => 4, 'value' => 'Nobody']]);
        $out = $this->scrubber()->json($json);

        $data = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('████ ████████', $data[0]['value']);
        $this->assertSame('<b>████</b> <i title="████████">x</i>', $data[0]['html']);
        $this->assertSame('Nobody', $data[1]['value']);
        $this->assertSame(3, $data[0]['id']);
        $clean = json_encode(['x' => 'Nobody/here']);
        $this->assertSame($clean, $this->scrubber()->json($clean), 'unchanged JSON keeps its bytes');
        $this->assertSame('not json ████', $this->scrubber()->json('not json Dana'), 'invalid JSON is masked as text');
    }
}
