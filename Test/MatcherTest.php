<?php

namespace Kanboard\Plugin\Veil\Test;

use Kanboard\Plugin\Veil\Core\Matcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MatcherTest extends TestCase
{
    /** Apply ranges as [[...]] so expectations read like the text. */
    private function mark(Matcher $m, string $text): string
    {
        $out = '';
        $at = 0;
        foreach ($m->ranges($text) as [$start, $end]) {
            $out .= substr($text, $at, $start - $at) . '[[' . substr($text, $start, $end - $start) . ']]';
            $at = $end;
        }

        return $out . substr($text, $at);
    }

    public static function termCases(): array
    {
        return [
            'case folding'             => [['Dana Whitlock'], 'ask DANA whitlock now', 'ask [[DANA whitlock]] now'],
            'word boundary'            => [['Dana'], 'Danagram and Dana', 'Danagram and [[Dana]]'],
            'longest first'            => [['Falcon', 'Project Falcon'], 'see Project Falcon.', 'see [[Project Falcon]].'],
            'whitespace between words' => [['Project Falcon'], "Project\n  Falcon", "[[Project\n  Falcon]]"],
            'no-break space is space'  => [['Project Falcon'], "Project\u{00A0}Falcon", "[[Project\u{00A0}Falcon]]"],
            'punctuation must match'   => [['Project Falcon'], 'Project-Falcon', 'Project-Falcon'],
            'separate terms stay apart' => [['Dana', 'Whitlock'], 'DanaWhitlock Dana-Whitlock', 'DanaWhitlock [[Dana]]-[[Whitlock]]'],
            'overlap merges'           => [['Northwind onboarding', 'onboarding deck'], 'Northwind onboarding deck', '[[Northwind onboarding deck]]'],
            'short terms ignored'      => [['ab', 'Al'], 'ab Al abc', 'ab Al abc'],
            'metacharacters literal'   => [['a.c (x)'], 'abc (x) a.c (x)', 'abc (x) [[a.c (x)]]'],
            'accented, composed'       => [['Tomás Ferreira'], 'Tom' . "a\u{0301}" . 's Ferreira', '[[Tom' . "a\u{0301}" . 's Ferreira]]'],
            'username with dot'        => [['priya.v'], 'by priya.v today', 'by [[priya.v]] today'],
            'email as a term'          => [['dana.whitlock@example.com'], 'mail dana.whitlock@example.com.', 'mail [[dana.whitlock@example.com]].'],
            'no terms'                 => [[], 'Dana', 'Dana'],
            'non-Latin'                => [['Ярослава'], 'от Ярослава!', 'от [[Ярослава]]!'],
        ];
    }

    #[DataProvider('termCases')]
    public function testTerms(array $terms, string $text, string $expected): void
    {
        if (!class_exists(\Normalizer::class) && str_contains($text, "\u{0301}")) {
            $this->markTestSkipped('intl not loaded');
        }
        $this->assertSame($expected, $this->mark(new Matcher($terms), $text));
    }

    public static function patternCases(): array
    {
        return [
            'email'            => ['contact', 'write to marcus.o@example.net now', 'write to [[marcus.o@example.net]] now'],
            'phone us'         => ['contact', 'call +1 (555) 013-4477 today', 'call [[+1 (555) 013-4477]] today'],
            'phone uk'         => ['contact', 'Call +44 20 7946 0958 for', 'Call [[+44 20 7946 0958]] for'],
            'phone dotted'     => ['contact', 'tel 555.013.4477', 'tel [[555.013.4477]]'],
            'version is not'   => ['contact', 'Kanboard v1.2.47 or 1.2.47', 'Kanboard v1.2.47 or 1.2.47'],
            'date is not'      => ['contact', 'due 2026-12-19 or 12/19/2026', 'due 2026-12-19 or 12/19/2026'],
            'task id is not'   => ['contact', 'see #101 and #4477', 'see #101 and #4477'],
            'short number not' => ['contact', 'room 4477', 'room 4477'],
            'money dollars'    => ['money', 'from $1,200.00 to $1,450.00', 'from [[$1,200.00]] to [[$1,450.00]]'],
            'money range'      => ['money', 'range $18M–$22M.', 'range [[$18M]]–[[$22M]].'],
            'money euro'       => ['money', 'pay €18M or 1 450 EUR', 'pay [[€18M]] or [[1 450 EUR]]'],
            'plain number not' => ['money', 'there are 1450 tasks', 'there are 1450 tasks'],
            'off by default'   => ['', 'marcus.o@example.net $5', 'marcus.o@example.net $5'],
        ];
    }

    #[DataProvider('patternCases')]
    public function testPatterns(string $category, string $text, string $expected): void
    {
        $m = new Matcher([], contact: $category === 'contact', money: $category === 'money');
        $this->assertSame($expected, $this->mark($m, $text));
    }

    public function testTermsAndPatternsCombine(): void
    {
        $m = new Matcher(['Elena Brandt'], contact: true);
        $this->assertSame(
            'CFO ([[Elena Brandt]], [[elena.brandt@northwind.example]])',
            $this->mark($m, 'CFO (Elena Brandt, elena.brandt@northwind.example)')
        );
    }

    public function testInvalidUtf8DoesNotThrow(): void
    {
        $m = new Matcher(['Dana'], contact: true, money: true);
        $this->assertIsArray($m->ranges("Dana \xE9 x"));
    }

    public function testFiveThousandTermsOverAMegabyteStayUnderOneSecond(): void
    {
        $terms = [];
        for ($i = 0; $i < 5000; $i++) {
            $terms[] = "Task title number $i about widget" . ($i % 97);
        }
        $text = str_repeat('Some ordinary words on a board with Task title number 42 about widget42 inside. ', 13000);
        $m = new Matcher($terms, contact: true, money: true);

        $start = microtime(true);
        $ranges = $m->ranges($text);
        $elapsed = microtime(true) - $start;

        $this->assertCount(13000, $ranges);
        $this->assertGreaterThan(1_000_000, strlen($text));
        $this->assertLessThan(1.0, $elapsed, sprintf('took %.3fs', $elapsed));
    }
}
