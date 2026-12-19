<?php

namespace Kanboard\Plugin\Veil\Core;

/**
 * Turns a sensitive value into a mask (spec R4). Pure: no Kanboard dependencies.
 *
 * plain() is for places that cannot hold markup (attributes, <title>, <option>, <textarea>, JSON); html() is for
 * text nodes and wraps the plain mask in a span the stylesheet draws. Lengths are counted in grapheme clusters so
 * "Tomás" and "👍🏽" mask to the width a reader sees. Outer whitespace is kept so text nodes keep their spacing.
 */
final class Masker
{
    public const STYLES = ['blocks', 'ascii', 'first', 'blur', 'pixelate'];
    public const DEFAULT_STYLE = 'blocks';

    private const BLOCK = '█';
    private const DOT = '•';
    private const SHADE = '▒';

    public static function plain(string $value, string $style): string
    {
        [$lead, $core, $trail] = self::split($value);
        if ($core === '') {
            return $lead . $trail;
        }

        return $lead . self::maskCore($core, self::style($style)) . $trail;
    }

    public static function html(string $value, string $style, string $label = 'hidden'): string
    {
        [$lead, $core, $trail] = self::split($value);
        if ($core === '') {
            return $lead . $trail;
        }
        $style = self::style($style);

        return $lead
            . '<span class="veil-mask veil-' . $style . '" role="img" aria-label="'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '">'
            . self::maskCore($core, $style)
            . '</span>'
            . $trail;
    }

    public static function style(string $style): string
    {
        return in_array($style, self::STYLES, true) ? $style : self::DEFAULT_STYLE;
    }

    private static function maskCore(string $core, string $style): string
    {
        $graphemes = self::graphemes($core);

        return match ($style) {
            'ascii' => str_repeat(self::DOT, count($graphemes)),
            'first' => $graphemes[0] . str_repeat(self::DOT, count($graphemes) - 1),
            'blur', 'pixelate' => self::perWord($graphemes, self::SHADE),
            default => self::perWord($graphemes, self::BLOCK),
        };
    }

    /** Each non-space grapheme becomes $glyph; whitespace stays, so word gaps survive. */
    private static function perWord(array $graphemes, string $glyph): string
    {
        $out = '';
        foreach ($graphemes as $g) {
            $out .= preg_match('/^\s+$/u', $g) ? $g : $glyph;
        }

        return $out;
    }

    /** @return list<string> */
    private static function graphemes(string $text): array
    {
        preg_match_all('/\X/u', $text, $m);

        return $m[0];
    }

    /** @return array{string, string, string} leading whitespace, core, trailing whitespace */
    private static function split(string $value): array
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = mb_scrub($value, 'UTF-8');
        }
        if (!preg_match('/^(\s*)(.*?)(\s*)$/us', $value, $m)) {
            return ['', $value, ''];
        }

        return [$m[1], $m[2], $m[3]];
    }
}
