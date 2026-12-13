<?php

namespace App\Text;

use League\HTMLToMarkdown\HtmlConverter;

/**
 * Turns the HTML that some schedules use for talk texts into Markdown.
 *
 * Pentabarf exports, such as FOSDEM's, give abstracts as HTML, while the app
 * stores talk texts as Markdown and escapes any HTML in them. Elements without
 * a Markdown equivalent are reduced to their text; scripts, styles, embedded
 * content and forms are dropped with their content.
 */
final class HtmlToMarkdown
{
    private const string HTML_PATTERN = '#</?(p|br|a|ul|ol|li|b|i|em|strong|code|pre|hr|h[1-6]|blockquote|div|span)\b[^>]*>#i';

    private static ?HtmlConverter $converter = null;

    /**
     * Whether the text looks like HTML rather than Markdown or plain text.
     */
    public static function isHtml(string $text): bool
    {
        return 1 === preg_match(self::HTML_PATTERN, $text);
    }

    public static function convert(string $html): string
    {
        self::$converter ??= new HtmlConverter([
            'header_style' => 'atx',
            'strip_tags' => true,
            'remove_nodes' => 'head script style template noscript iframe object embed form button input select textarea svg math',
            'hard_break' => true,
            'list_item_style' => '-',
        ]);

        return trim(self::$converter->convert($html));
    }
}
