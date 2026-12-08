<?php

namespace App\Tests\Text;

use App\Text\MarkdownRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MarkdownRendererTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMarkdown(): iterable
    {
        yield 'empty' => ["  \n ", ''];
        yield 'paragraphs and line breaks' => ["One\ntwo\n\nThree", "<p>One<br>\ntwo</p>\n<p>Three</p>\n"];
        yield 'emphasis' => ['*a* **b** ~~c~~ `d`', "<p><em>a</em> <strong>b</strong> <del>c</del> <code>d</code></p>\n"];
        yield 'lists' => ["- a\n- b", "<ul>\n<li>a</li>\n<li>b</li>\n</ul>\n"];
        yield 'inline html is escaped' => ['a <b onclick="x()">b</b>', "<p>a &lt;b onclick=\"x()\"&gt;b&lt;/b&gt;</p>\n"];
        yield 'raw html is escaped' => ['<script>alert(1)</script> <b>x</b>', "&lt;script&gt;alert(1)&lt;/script&gt; &lt;b&gt;x&lt;/b&gt;\n"];
        yield 'html block is escaped' => ["<div onclick=\"x()\">\nhi\n</div>", "&lt;div onclick=\"x()\"&gt;\nhi\n&lt;/div&gt;\n"];
        yield 'links get rel' => ['[site](https://example.org)', "<p><a rel=\"nofollow noopener noreferrer\" href=\"https://example.org\">site</a></p>\n"];
        yield 'bare urls become links' => ['see https://example.org/x', "<p>see <a rel=\"nofollow noopener noreferrer\" href=\"https://example.org/x\">https://example.org/x</a></p>\n"];
        yield 'unsafe links are removed' => ['[x](javascript:alert(1))', "<p><a>x</a></p>\n"];
        yield 'images become links' => ['![a cat](https://example.org/cat.png)', "<p><a rel=\"nofollow noopener noreferrer\" href=\"https://example.org/cat.png\">a cat</a></p>\n"];
        yield 'images in links become text' => ['[![logo](https://example.org/l.png)](https://example.org)', "<p><a rel=\"nofollow noopener noreferrer\" href=\"https://example.org\">logo</a></p>\n"];
        yield 'headings become bold paragraphs' => ["# Big *news*\ntext", "<p><strong>Big <em>news</em></strong></p>\n<p>text</p>\n"];
    }

    #[DataProvider('provideMarkdown')]
    public function testRender(string $markdown, string $html): void
    {
        self::assertSame($html, (new MarkdownRenderer())->toHtml($markdown));
    }

    public function testDeepNestingIsLimited(): void
    {
        $html = (new MarkdownRenderer())->toHtml(str_repeat('>', 1000).' deep');

        self::assertLessThanOrEqual(25, substr_count($html, '<blockquote>'));
    }
}
