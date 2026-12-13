<?php

namespace App\Tests\Text;

use App\Text\HtmlToMarkdown;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HtmlToMarkdownTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function texts(): iterable
    {
        yield 'paragraph' => ['<p>Hello</p>', true];
        yield 'line break' => ['One<br />two', true];
        yield 'markdown' => ['Some *Markdown* with <angle brackets>', false];
        yield 'plain text' => ['1 < 2 and 3 > 2', false];
    }

    #[DataProvider('texts')]
    public function testDetectsHtml(string $text, bool $isHtml): void
    {
        self::assertSame($isHtml, HtmlToMarkdown::isHtml($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function conversions(): iterable
    {
        yield 'paragraphs' => ["<p>One\n  line</p><p>Two</p>", "One line\n\nTwo"];
        yield 'line break' => ['<p>One<br/>two</p>', "One\ntwo"];
        yield 'heading' => ['<h2>Agenda</h2><p>Text</p>', "## Agenda\n\nText"];
        yield 'list' => ['<ul><li>One</li><li>Two</li></ul>', "- One\n- Two"];
        yield 'link and emphasis' => ['<p><strong>See</strong> the <a href="https://example.org/">site</a></p>', '**See** the [site](https://example.org/)'];
        yield 'script' => ['<p>Text</p><script>alert(1)</script><style>p {}</style>', 'Text'];
        yield 'embedded content and forms' => ['<p>Text</p><iframe src="https://example.org/">Frame</iframe><form><button>Send</button><textarea>Input</textarea></form><svg><text>Drawing</text></svg>', 'Text'];
        yield 'other elements' => ['<div><span class="x">Text</span> <abbr>FOSS</abbr></div>', 'Text FOSS'];
    }

    #[DataProvider('conversions')]
    public function testConverts(string $html, string $markdown): void
    {
        self::assertSame($markdown, HtmlToMarkdown::convert($html));
    }
}
