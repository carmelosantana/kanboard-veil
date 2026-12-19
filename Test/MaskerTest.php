<?php

namespace Kanboard\Plugin\Veil\Test;

use Kanboard\Plugin\Veil\Core\Masker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MaskerTest extends TestCase
{
    public static function plainCases(): array
    {
        return [
            'blocks keeps word gaps'      => ['blocks', 'Dana Whitlock', '████ ████████'],
            'blocks counts graphemes'     => ['blocks', 'Tomás Ferreira', '█████ ████████'],
            'ascii hides word gaps'       => ['ascii', 'Dana Whitlock', '•••••••••••••'],
            'first keeps one initial'     => ['first', 'Priya Venkataraman', 'P•••••••••••••••••'],
            'first on one word'           => ['first', 'Northwind', 'N••••••••'],
            'first with accented initial' => ['first', 'Élodie Brun', 'É••••••••••'],
            'blur keeps word gaps'        => ['blur', 'Dana Whitlock', '▒▒▒▒ ▒▒▒▒▒▒▒▒'],
            'pixelate keeps word gaps'    => ['pixelate', 'Dana Whitlock', '▒▒▒▒ ▒▒▒▒▒▒▒▒'],
            'emoji is one grapheme'       => ['blocks', 'ok 👍🏽', '██ █'],
            'outer whitespace kept'       => ['blocks', '  Dana  ', '  ████  '],
            'empty stays empty'           => ['ascii', '', ''],
            'whitespace only stays'       => ['first', '   ', '   '],
            'unknown style falls back'    => ['shiny', 'Dana', '████'],
        ];
    }

    #[DataProvider('plainCases')]
    public function testPlain(string $style, string $input, string $expected): void
    {
        $this->assertSame($expected, Masker::plain($input, $style));
    }

    public function testHtmlWrapsTheMaskAndKeepsOuterWhitespaceOutside(): void
    {
        $this->assertSame(
            ' <span class="veil-mask veil-blur" role="img" aria-label="hidden">▒▒▒▒</span> ',
            Masker::html(' Dana ', 'blur')
        );
        $this->assertSame('', Masker::html('', 'blocks'));
        $this->assertSame("\n", Masker::html("\n", 'blocks'));
    }

    public function testInvalidUtf8IsMaskedNotPassedThrough(): void
    {
        foreach (Masker::STYLES as $style) {
            $out = Masker::plain("Dan\xE9 W", $style);
            $this->assertTrue(mb_check_encoding($out, 'UTF-8'), $style);
            $this->assertStringNotContainsString('an', $out, $style);
        }
    }

    public function testHtmlEscapesTheLabel(): void
    {
        $this->assertStringContainsString('aria-label="&quot;x&quot;"', Masker::html('Dana', 'blocks', '"x"'));
    }

    public static function styles(): array
    {
        return array_map(fn ($s) => [$s], Masker::STYLES);
    }

    #[DataProvider('styles')]
    public function testNoInputCharacterSurvivesExceptTheInitialOfFirst(string $style): void
    {
        $input = 'Marcus Oyelaran <marcus.o@example.net> +1 (555) 013-4477 $1,200.00';
        $out = Masker::plain($input, $style);
        $allowed = ['█', '•', '▒', ' '];
        if ($style === 'first') {
            $allowed[] = 'M';
        }
        foreach (preg_split('//u', $out, -1, PREG_SPLIT_NO_EMPTY) as $char) {
            $this->assertContains($char, $allowed, "style $style leaked '$char'");
        }
        $this->assertSame(mb_strlen($input), mb_strlen($out), 'length preserved');
    }
}
