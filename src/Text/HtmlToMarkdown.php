<?php

namespace App\Text;

/**
 * Turns the HTML that some schedules use for talk texts into Markdown.
 *
 * Pentabarf exports, such as FOSDEM's, give abstracts as HTML, while the app
 * stores talk texts as Markdown and escapes any HTML in them. This keeps
 * paragraphs, line breaks, headings, lists, quotes, code, emphasis and links;
 * other elements are reduced to their text, and scripts and styles dropped.
 */
final class HtmlToMarkdown
{
    private const string HTML_PATTERN = '#</?(p|br|a|ul|ol|li|b|i|em|strong|code|pre|hr|h[1-6]|blockquote|div|span)\b[^>]*>#i';

    /**
     * Whether the text looks like HTML rather than Markdown or plain text.
     */
    public static function isHtml(string $text): bool
    {
        return 1 === preg_match(self::HTML_PATTERN, $text);
    }

    public static function convert(string $html): string
    {
        $document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html, \LIBXML_NOERROR);
        $body = $document->body;
        if (null === $body) {
            return '';
        }

        return self::tidy(self::children($body));
    }

    /**
     * Removes trailing spaces and extra blank lines.
     */
    private static function tidy(string $markdown): string
    {
        $markdown = preg_replace('/[ \t]+\n/', "\n", $markdown) ?? $markdown;
        $markdown = preg_replace('/\n{3,}/', "\n\n", $markdown) ?? $markdown;

        return trim($markdown);
    }

    private static function children(\Dom\Node $node): string
    {
        $markdown = '';
        foreach ($node->childNodes as $child) {
            $markdown .= self::node($child);
        }

        return $markdown;
    }

    private static function node(\Dom\Node $node): string
    {
        if ($node instanceof \Dom\Text) {
            return self::escape(preg_replace('/\s+/', ' ', $node->data) ?? $node->data);
        }

        if (!$node instanceof \Dom\Element) {
            return '';
        }

        $name = strtolower($node->localName);

        return match ($name) {
            'script', 'style', 'template', 'head' => '',
            'p', 'div', 'section', 'article', 'header', 'footer', 'figure', 'table', 'tr', 'dl', 'dt', 'dd' => self::block(self::lines(self::children($node))),
            'br' => "\\\n",
            'hr' => self::block('---'),
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => self::heading((int) $name[1], self::children($node)),
            'strong', 'b' => self::wrap('**', self::children($node)),
            'em', 'i' => self::wrap('*', self::children($node)),
            'del', 's', 'strike' => self::wrap('~~', self::children($node)),
            'code' => self::code($node->textContent ?? ''),
            'pre' => self::pre($node->textContent ?? ''),
            'a' => self::link($node),
            'ul', 'ol' => self::listing($node, 'ol' === $name),
            'blockquote' => self::block(self::prefix(self::tidy(self::children($node)), '> ', '> ')),
            'td', 'th' => self::children($node).' ',
            default => self::children($node),
        };
    }

    private static function block(string $markdown): string
    {
        $markdown = trim($markdown);

        return '' === $markdown ? '' : "\n\n".$markdown."\n\n";
    }

    /**
     * Removes the spaces that HTML's line breaks leave at the start of lines.
     */
    private static function lines(string $markdown): string
    {
        return preg_replace('/\n +/', "\n", $markdown) ?? $markdown;
    }

    private static function heading(int $level, string $text): string
    {
        $text = trim(str_replace("\\\n", ' ', $text));

        return '' === $text ? '' : self::block(str_repeat('#', $level).' '.$text);
    }

    private static function wrap(string $marker, string $text): string
    {
        $trimmed = trim($text);
        if ('' === $trimmed) {
            return $text;
        }

        // Spaces belong outside the markers, or they would not count as emphasis.
        $before = ltrim($text) !== $text ? ' ' : '';
        $after = rtrim($text) !== $text ? ' ' : '';

        return $before.$marker.$trimmed.$marker.$after;
    }

    private static function code(string $code): string
    {
        $code = preg_replace('/\s+/', ' ', $code) ?? $code;
        if ('' === trim($code)) {
            return $code;
        }

        $fence = str_repeat('`', self::longestRun($code, '`') + 1);
        $padding = str_starts_with($code, '`') || str_ends_with($code, '`') ? ' ' : '';

        return $fence.$padding.$code.$padding.$fence;
    }

    private static function pre(string $code): string
    {
        $code = trim($code, "\n");
        if ('' === trim($code)) {
            return '';
        }

        $fence = str_repeat('`', max(3, self::longestRun($code, '`') + 1));

        return "\n\n".$fence."\n".$code."\n".$fence."\n\n";
    }

    private static function link(\Dom\Element $link): string
    {
        $text = trim(self::children($link));
        $href = trim($link->getAttribute('href') ?? '');
        if ('' === $href || 1 !== preg_match('#^(https?://|mailto:)#i', $href)) {
            return $text;
        }

        $href = str_replace([' ', '(', ')', '<', '>'], ['%20', '%28', '%29', '%3C', '%3E'], $href);
        if ('' === $text) {
            $text = self::escape($href);
        }

        return '['.$text.']('.$href.')';
    }

    private static function listing(\Dom\Element $list, bool $ordered): string
    {
        $items = [];
        $number = $ordered ? max(1, (int) ($list->getAttribute('start') ?? 1)) : 1;
        foreach ($list->childNodes as $child) {
            if (!$child instanceof \Dom\Element || 'li' !== strtolower($child->localName)) {
                continue;
            }

            $marker = $ordered ? ($number++).'. ' : '- ';
            // A nested list follows its item's text directly, or the list would become loose.
            $content = self::tidy(self::lines(self::children($child)));
            $content = preg_replace('/\n\n(?=(?:-|\d+\.) )/', "\n", $content) ?? $content;
            $items[] = self::prefix($content, $marker, str_repeat(' ', \strlen($marker)));
        }

        return self::block(implode("\n", $items));
    }

    /**
     * Prefixes the first line with $first and all others with $other.
     */
    private static function prefix(string $text, string $first, string $other): string
    {
        $lines = explode("\n", $text);
        foreach ($lines as $i => $line) {
            $lines[$i] = 0 === $i ? $first.$line : ('' === $line ? rtrim($other) : $other.$line);
        }

        return implode("\n", $lines);
    }

    private static function escape(string $text): string
    {
        $text = addcslashes($text, '\\`*_[]<');

        // At the start of a block, "1. ", "- ", "# " or "> " would start a list, a heading or a quote.
        $text = preg_replace('/^(\d+)\.(?= )/', '$1\\.', $text) ?? $text;

        return preg_replace('/^([-+#>])(?= )/', '\\\\$1', $text) ?? $text;
    }

    private static function longestRun(string $text, string $character): int
    {
        preg_match_all('/'.preg_quote($character, '/').'+/', $text, $matches);

        return max([0, ...array_map(strlen(...), $matches[0])]);
    }
}
