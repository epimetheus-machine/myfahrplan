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
        yield 'line break' => ['<p>One<br/>two</p>', "One\\\ntwo"];
        yield 'emphasis' => ['<p><strong>Bold</strong>, <em>italic</em> and <del>gone</del></p>', '**Bold**, *italic* and ~~gone~~'];
        yield 'link' => ['<a href="https://example.org/a_(b)">site</a>', '[site](https://example.org/a_%28b%29)'];
        yield 'unsafe link' => ['<a href="javascript:alert(1)">site</a>', 'site'];
        yield 'heading' => ['<h2>Agenda</h2><p>Text</p>', "## Agenda\n\nText"];
        yield 'list' => ['<ul><li>One</li><li>Two<ul><li>Nested</li></ul></li></ul>', "- One\n- Two\n  - Nested"];
        yield 'ordered list' => ['<ol start="3"><li>Three</li><li>Four</li></ol>', "3. Three\n4. Four"];
        yield 'code' => ['<p>Run <code>a`b</code></p>', 'Run ``a`b``'];
        yield 'code block' => ["<pre><code>if (a) {\n  b();\n}</code></pre>", "```\nif (a) {\n  b();\n}\n```"];
        yield 'quote' => ['<blockquote><p>One</p><p>Two</p></blockquote>', "> One\n>\n> Two"];
        yield 'rule' => ['<p>One</p><hr /><p>Two</p>', "One\n\n---\n\nTwo"];
        yield 'markdown characters' => ['<p>2. *not* a_list</p>', '2\\. \\*not\\* a\\_list'];
        yield 'script' => ['<p>Text<script>alert(1)</script></p>', 'Text'];
        yield 'other elements' => ['<div><span class="x">Text</span> <abbr>FOSS</abbr></div>', 'Text FOSS'];
    }

    #[DataProvider('conversions')]
    public function testConverts(string $html, string $markdown): void
    {
        self::assertSame($markdown, HtmlToMarkdown::convert($html));
    }
}
