<?php

namespace Kanboard\Plugin\Veil\Test;

use Kanboard\Plugin\Veil\Core\Matcher;
use Kanboard\Plugin\Veil\Core\OutputFilter;
use Kanboard\Plugin\Veil\Core\Scrubber;
use PHPUnit\Framework\TestCase;

class OutputFilterTest extends TestCase
{
    private function filter(array $headers, bool $xhr = false, ?\Closure $factory = null): OutputFilter
    {
        $factory ??= fn () => new Scrubber(new Matcher(['Dana Whitlock']), 'blocks');

        return new OutputFilter($factory, fn () => $headers, $xhr, '<p>neutral</p>');
    }

    public function testHtmlAndHeaderlessBodiesAreScrubbed(): void
    {
        $this->assertSame('<p>████ ████████</p>', strip_tags($this->filter(['Content-Type: text/html; charset=utf-8'])->filter('<p>Dana Whitlock</p>'), '<p>'));
        $this->assertStringNotContainsString('Dana', $this->filter([])->filter('<p>Dana Whitlock</p>'));
    }

    public function testJsonOnlyForXhr(): void
    {
        $json = '{"label":"Dana Whitlock"}';
        $this->assertSame($json, $this->filter(['Content-Type: application/json'])->filter($json));
        $out = $this->filter(['Content-Type: application/json'], xhr: true)->filter($json);
        $this->assertSame(['label' => '████ ████████'], json_decode($out, true, 512, JSON_THROW_ON_ERROR));
    }

    public function testOtherTypesAreUntouched(): void
    {
        foreach (['text/csv', 'image/png', 'application/octet-stream', 'text/calendar'] as $type) {
            $this->assertSame('Dana Whitlock', $this->filter(["Content-Type: $type"])->filter('Dana Whitlock'), $type);
        }
    }

    public function testIntermediatePhasesAreHeldAndTheWholeBodyIsScrubbedOnce(): void
    {
        $calls = 0;
        $filter = $this->filter(['Content-Type: text/html'], factory: function () use (&$calls) {
            $calls++;

            return new Scrubber(new Matcher(['Dana Whitlock']), 'blocks');
        });

        $this->assertSame('', $filter->callback('<p>Dana Whit', PHP_OUTPUT_HANDLER_START));
        $this->assertSame('', $filter->callback('', PHP_OUTPUT_HANDLER_FLUSH));
        $this->assertSame('', $filter->callback('lock</p>', PHP_OUTPUT_HANDLER_WRITE));
        $out = $filter->callback('', PHP_OUTPUT_HANDLER_FINAL);

        $this->assertStringNotContainsString('Dana', $out);
        $this->assertSame(1, $calls);
    }

    public function testCleanDiscardsWhatWasHeld(): void
    {
        $filter = $this->filter(['Content-Type: text/html']);
        $filter->callback('<p>discarded Dana Whitlock</p>', PHP_OUTPUT_HANDLER_START);
        $filter->callback('', PHP_OUTPUT_HANDLER_CLEAN);

        $this->assertSame('<p>kept</p>', $filter->callback('<p>kept</p>', PHP_OUTPUT_HANDLER_FINAL));
    }

    public function testAFailingScrubReturnsTheNeutralPageNeverTheOriginal(): void
    {
        $filter = $this->filter(['Content-Type: text/html'], factory: fn () => throw new \RuntimeException('db gone'));

        $this->assertSame('<p>neutral</p>', $filter->callback('<p>Dana Whitlock</p>', PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FINAL));
    }

    public function testARealBufferIsScrubbed(): void
    {
        $level = ob_get_level();
        $filter = $this->filter(['Content-Type: text/html']);
        ob_start([$filter, 'callback']);
        echo '<p>Dana ';
        ob_flush();
        echo 'Whitlock</p>';
        ob_start();
        echo '<b>nested</b>';
        $filter->flushFromShutdown();

        $this->assertSame($level, ob_get_level());
        $this->expectOutputRegex('#^<p><span class="veil-mask veil-blocks"[^>]*>████ ████████</span></p><b>nested</b>$#u');
    }
}
