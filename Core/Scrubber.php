<?php

namespace Kanboard\Plugin\Veil\Core;

/**
 * Masks sensitive text in an HTML document or fragment, or in a JSON body (spec R3–R5). Pure.
 *
 * A single pass over the markup: tags, comments, raw-text elements and text. Only tokens that change are rewritten,
 * so a page with nothing to mask comes back byte-identical. Values are HTML-decoded before matching and re-escaped
 * after. A POST form in which a submitted value changed is marked read-only (R5).
 */
final class Scrubber
{
    public const ZONE_OPEN = '<!--veil:zone-->';
    public const ZONE_CLOSE = '<!--/veil:zone-->';
    public const MASKED_FIELD = 'veil_masked';

    private const PLAIN_ATTRIBUTES = ['title', 'alt', 'aria-label', 'placeholder', 'value', 'label', 'content'];
    /** Veil's own numbers for telling tabs apart. A saved word such as "123" must not change them. */
    private const OWN_ATTRIBUTES = ['data-veil-user', 'data-veil-revision'];
    /** Elements whose text is plain (no markup allowed or meaningful). */
    private const PLAIN_TEXT = ['title', 'option', 'textarea'];
    /** Elements whose content is raw text up to the closing tag. */
    private const RAW_TEXT = ['script', 'style', 'textarea', 'title'];

    private const TAG = '/\G<(\/?)([a-zA-Z][a-zA-Z0-9:-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/';
    private const ATTRIBUTE = '/([^\s"\'>\/=]+)(?:(\s*=\s*)(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/';

    private bool $rootDone = false;
    /** Inner scrubbers (templates, JSON fragments) inherit the zone and may be plain-only. */
    private int $baseZone = 0;
    private bool $plainOnly = false;
    private int $zoneDepth = 0;
    private int $svgDepth = 0;
    private bool $inOption = false;
    /** @var list<array{index: int, masked: bool}> */
    private array $forms = [];
    /** @var list<string> output tokens; forms patch theirs by index */
    private array $out = [];

    /**
     * @param array<string, ?string> $rootAttributes added to the first <html> tag (null value: boolean attribute)
     */
    public function __construct(
        private Matcher $matcher,
        private string $style,
        private bool $descriptions = false,
        private array $rootAttributes = [],
        private string $label = 'hidden',
        private string $lockedNote = '',
    ) {
        $this->style = Masker::style($style);
    }

    public function html(string $html): string
    {
        if (!mb_check_encoding($html, 'UTF-8')) {
            $html = mb_scrub($html, 'UTF-8');
        }
        $this->out = [];
        $this->forms = [];
        $this->zoneDepth = $this->baseZone;
        $this->svgDepth = 0;
        $this->inOption = false;

        $length = strlen($html);
        $at = 0;
        while ($at < $length) {
            $lt = strpos($html, '<', $at);
            if ($lt === false) {
                $this->text(substr($html, $at));
                break;
            }
            if ($lt > $at) {
                $this->text(substr($html, $at, $lt - $at));
                $at = $lt;
            }
            $at = $this->markup($html, $at);
        }
        foreach ($this->forms as $form) {
            $this->closeForm();
        }

        return implode('', $this->out);
    }

    public function json(string $json): string
    {
        try {
            $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            return $this->plain($json);
        }
        $changed = false;
        $data = $this->jsonValue($data, $changed);

        return $changed ? (string) json_encode($data, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) : $json;
    }

    /** Handle the markup starting at $at (a '<'); returns the offset after it. */
    private function markup(string $html, int $at): int
    {
        if (substr_compare($html, '<!--', $at, 4) === 0) {
            $end = strpos($html, '-->', $at + 4);
            $end = $end === false ? strlen($html) : $end + 3;
            $comment = substr($html, $at, $end - $at);
            if ($comment === self::ZONE_OPEN) {
                $this->zoneDepth++;
            } elseif ($comment === self::ZONE_CLOSE) {
                $this->zoneDepth = max(0, $this->zoneDepth - 1);
            } elseif ($end === strlen($html) && !str_ends_with($comment, '-->')) {
                // An unterminated comment would swallow the rest; treat it as text.
                $this->text($comment);
            } else {
                // Comments are not shown, but they are in the body: mask terms in them too.
                $this->out[] = '<!--' . $this->plain(substr($comment, 4, -3)) . '-->';
            }

            return $end;
        }
        if (!preg_match(self::TAG, $html, $m, 0, $at)) {
            // A '<' that does not open a tag is text.
            $next = strpos($html, '<', $at + 1);
            $end = $next === false ? strlen($html) : $next;
            $this->text(substr($html, $at, $end - $at));

            return $end;
        }

        $closing = $m[1] === '/';
        $name = strtolower($m[2]);
        $end = $at + strlen($m[0]);

        if ($closing) {
            $this->closeTag($name);
            $this->out[] = $m[0];

            return $end;
        }

        $attributes = $m[3];
        $this->openTag($name, $m[0], $attributes);

        if (in_array($name, self::RAW_TEXT, true) && !str_ends_with(rtrim($attributes), '/')) {
            $close = stripos($html, '</' . $name, $end);
            $close = $close === false ? strlen($html) : $close;
            $this->rawText($name, $attributes, substr($html, $end, $close - $end));

            return $close;
        }

        return $end;
    }

    private function openTag(string $name, string $tag, string $attributes): void
    {
        if ($name === 'svg') {
            $this->svgDepth++;
        }
        if ($name === 'option' || $name === 'select') {
            $this->inOption = $name === 'option';
        }

        [$tag, $submittedChanged] = $this->rewriteAttributes($name, $tag, $attributes);

        if ($name === 'html' && !$this->rootDone && $this->rootAttributes !== []) {
            $this->rootDone = true;
            $extra = '';
            foreach ($this->rootAttributes as $key => $value) {
                $extra .= ' ' . $key . ($value === null ? '' : '="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"');
            }
            $tag = substr($tag, 0, -1) . $extra . '>';
        }

        if ($name === 'form') {
            if (preg_match('/\bmethod\s*=\s*(["\']?)post\1/i', $attributes)) {
                $this->forms[] = ['index' => count($this->out), 'masked' => false];
            } else {
                $this->forms[] = ['index' => -1, 'masked' => false];
            }
        }

        $this->out[] = $tag;
        if ($submittedChanged) {
            $this->markForm();
        }
    }

    private function closeTag(string $name): void
    {
        if ($name === 'svg') {
            $this->svgDepth = max(0, $this->svgDepth - 1);
        }
        if ($name === 'option' || $name === 'select') {
            $this->inOption = false;
        }
        if ($name === 'form' && $this->forms !== []) {
            $this->closeForm();
        }
    }

    private function closeForm(): void
    {
        $form = array_pop($this->forms);
        if ($form === null || $form['index'] < 0 || !$form['masked']) {
            return;
        }
        $tag = $this->out[$form['index']];
        $note = $this->lockedNote === '' ? '' : '="' . htmlspecialchars($this->lockedNote, ENT_QUOTES, 'UTF-8') . '"';
        $this->out[$form['index']] = substr($tag, 0, -1) . ' data-veil-locked' . $note . '>'
            . '<input type="hidden" name="' . self::MASKED_FIELD . '" value="1">';
    }

    private function markForm(): void
    {
        $top = count($this->forms) - 1;
        if ($top >= 0) {
            $this->forms[$top]['masked'] = true;
        }
    }

    private function rawText(string $name, string $attributes, string $content): void
    {
        if ($content === '') {
            return;
        }
        if ($name === 'style') {
            $this->out[] = $content;

            return;
        }
        if ($name === 'script') {
            $type = strtolower((string) $this->attributeValue($attributes, 'type'));
            if ($type === 'text/template') {
                $this->out[] = $this->template($content);
            } elseif ($type === 'application/json' || str_ends_with($type, '+json')) {
                $this->out[] = $this->json($content);
            } else {
                $this->out[] = $content;
            }

            return;
        }
        // title, textarea: plain text, HTML-escaped.
        $masked = $this->escapedPlain($content, $this->zoneDepth > 0);
        $this->out[] = $masked;
        if ($name === 'textarea' && $masked !== $content) {
            $this->markForm();
        }
    }

    /** text/template: tooltip HTML is scrubbed as a fragment; the editor's escaped Markdown as plain text. */
    private function template(string $content): string
    {
        if (preg_match('/<[a-zA-Z!\/]/', $content)) {
            $inner = new self($this->matcher, $this->style, $this->descriptions, [], $this->label, $this->lockedNote);
            $inner->baseZone = $this->zoneDepth;

            return $inner->html($content);
        }
        $masked = $this->escapedPlain($content, $this->descriptions || $this->zoneDepth > 0);
        if ($masked !== $content) {
            $this->markForm();
        }

        return $masked;
    }

    private function text(string $text): void
    {
        if ($text === '') {
            return;
        }
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = $this->plainOnly || $this->svgDepth > 0 || $this->inOption;
        $ranges = $this->zoneDepth > 0 ? $this->whole($decoded) : $this->matcher->ranges($decoded);
        if ($ranges === []) {
            $this->out[] = $text;

            return;
        }
        $this->out[] = $this->apply($decoded, $ranges, $plain ? 'plain' : 'html', true);
    }

    /** @return array{string, bool} the rewritten tag, and whether a submitted value changed */
    private function rewriteAttributes(string $element, string $tag, string $attributes): array
    {
        if ($attributes === '' || !preg_match_all(self::ATTRIBUTE, $attributes, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return [$tag, false];
        }
        $offset = strlen('<' . $element);
        $rebuilt = '';
        $cursor = 0;
        $changed = false;
        $submitted = false;

        foreach ($all as $m) {
            if (!isset($m[2]) || $m[2][1] < 0) {
                continue;
            }
            $name = strtolower($m[1][0]);
            $raw = null;
            foreach ([3, 4, 5] as $group) {
                if (isset($m[$group]) && $m[$group][1] >= 0) {
                    $raw = $m[$group][0];
                    break;
                }
            }
            if ($raw === null) {
                continue;
            }
            $new = $this->attribute($name, $raw);
            if ($new === null) {
                continue;
            }
            $valueStart = $m[2][1] + strlen($m[2][0]);
            $valueEnd = $m[0][1] + strlen($m[0][0]);
            $rebuilt .= substr($attributes, $cursor, $valueStart - $cursor) . '"' . $new . '"';
            $cursor = $valueEnd;
            $changed = true;
            if ($name === 'value' && in_array($element, ['input', 'option', 'button'], true)) {
                $submitted = true;
            }
        }
        if (!$changed) {
            return [$tag, false];
        }
        $rebuilt .= substr($attributes, $cursor);

        return ['<' . substr($tag, 1, $offset - 1) . $rebuilt . '>', $submitted];
    }

    /** @return ?string the new escaped attribute value, or null when unchanged */
    private function attribute(string $name, string $raw): ?string
    {
        if (in_array($name, self::OWN_ATTRIBUTES, true)) {
            return null;
        }
        $zone = $this->zoneDepth > 0;
        $value = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if ($name === 'href') {
            if (!preg_match('/^\s*(mailto:|tel:)(.*)$/is', $value, $h) || trim($h[2]) === '') {
                return null;
            }

            return htmlspecialchars($h[1] . Masker::plain($h[2], $this->style), ENT_QUOTES, 'UTF-8');
        }
        if (str_starts_with($name, 'data-')) {
            $trimmed = ltrim($value);
            if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
                $json = $this->json($value);

                return $json === $value ? null : htmlspecialchars($json, ENT_QUOTES, 'UTF-8');
            }
        } elseif (!in_array($name, self::PLAIN_ATTRIBUTES, true)) {
            return null;
        }

        $masked = $zone ? $this->maskWhole($value) : $this->plain($value);

        return $masked === $value ? null : htmlspecialchars($masked, ENT_QUOTES, 'UTF-8');
    }

    private function jsonValue(mixed $value, bool &$changed): mixed
    {
        if (is_string($value)) {
            $new = preg_match('/<[a-zA-Z\/][^>]*>/', $value)
                ? (new self($this->matcher, $this->style, $this->descriptions, [], $this->label, $this->lockedNote))->plainFragment($value)
                : $this->plain($value);
            $changed = $changed || $new !== $value;

            return $new;
        }
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = $this->jsonValue($v, $changed);
            }

            return $value;
        }
        if ($value instanceof \stdClass) {
            foreach (get_object_vars($value) as $k => $v) {
                $value->{$k} = $this->jsonValue($v, $changed);
            }
        }

        return $value;
    }

    /** An HTML fragment inside JSON: scrubbed as HTML, but masks are plain glyphs (no markup injected). */
    private function plainFragment(string $html): string
    {
        $this->plainOnly = true;

        return $this->html($html);
    }

    /** Decoded value in, decoded value out, with plain masks. */
    private function plain(string $value): string
    {
        $ranges = $this->matcher->ranges($value);

        return $ranges === [] ? $value : $this->apply($value, $ranges, 'plain', false);
    }

    private function maskWhole(string $value): string
    {
        return Masker::plain($value, $this->style);
    }

    /** Escaped raw text (title, textarea, editor template) in, escaped out; unchanged bytes when nothing matches. */
    private function escapedPlain(string $content, bool $whole): string
    {
        $decoded = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $ranges = $whole ? $this->whole($decoded) : $this->matcher->ranges($decoded);

        return $ranges === [] ? $content : $this->apply($decoded, $ranges, 'plain', true);
    }

    /** @return list<array{int, int}> one range over every non-blank run of the text */
    private function whole(string $text): array
    {
        if (!preg_match_all('/\S(?:.*\S)?/su', $text, $m, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        return array_map(static fn (array $hit) => [$hit[1], $hit[1] + strlen($hit[0])], $m[0]);
    }

    /**
     * @param list<array{int, int}> $ranges
     * @param 'plain'|'html' $mode
     */
    private function apply(string $text, array $ranges, string $mode, bool $escape): string
    {
        $out = '';
        $at = 0;
        $e = static fn (string $s): string => $escape ? htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $s;
        foreach ($ranges as [$start, $end]) {
            $out .= $e(substr($text, $at, $start - $at));
            $part = substr($text, $start, $end - $start);
            $out .= $mode === 'html'
                ? Masker::html($part, $this->style, $this->label)
                : $e(Masker::plain($part, $this->style));
            $at = $end;
        }

        return $out . $e(substr($text, $at));
    }

    private function attributeValue(string $attributes, string $wanted): ?string
    {
        if (!preg_match_all(self::ATTRIBUTE, $attributes, $all, PREG_SET_ORDER)) {
            return null;
        }
        foreach ($all as $m) {
            if (strtolower($m[1]) === $wanted) {
                $value = '';
                foreach ([3, 4, 5] as $group) {
                    if (($m[$group] ?? '') !== '') {
                        $value = $m[$group];
                        break;
                    }
                }

                return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return null;
    }
}
