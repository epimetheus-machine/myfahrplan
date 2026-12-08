<?php

namespace App\Text;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Node;

/**
 * Renders Markdown from schedules and users as safe HTML.
 *
 * A restricted subset of CommonMark: raw HTML is escaped, unsafe links are
 * removed, and links get rel="nofollow noopener noreferrer". Images become
 * links, so that text never makes the browser load anything from elsewhere,
 * and headings become bold paragraphs, so that they do not break the
 * page's outline. Single line breaks are kept, as people expect in notes.
 */
final class MarkdownRenderer
{
    private const int MAX_NESTING_LEVEL = 20;

    private ?MarkdownConverter $converter = null;

    public function toHtml(string $markdown): string
    {
        if ('' === trim($markdown)) {
            return '';
        }

        return $this->converter()->convert($markdown)->getContent();
    }

    private function converter(): MarkdownConverter
    {
        if (null === $this->converter) {
            $environment = new Environment([
                'html_input' => 'escape',
                'allow_unsafe_links' => false,
                'max_nesting_level' => self::MAX_NESTING_LEVEL,
                'renderer' => ['soft_break' => "<br>\n"],
                'external_link' => [
                    'internal_hosts' => [],
                    'nofollow' => 'external',
                    'noopener' => 'external',
                    'noreferrer' => 'external',
                ],
            ]);
            $environment->addExtension(new CommonMarkCoreExtension());
            $environment->addExtension(new AutolinkExtension());
            $environment->addExtension(new StrikethroughExtension());
            $environment->addExtension(new ExternalLinkExtension());
            // Before the external link extension marks the links (priority -50).
            $environment->addEventListener(DocumentParsedEvent::class, self::restrict(...), 0);

            $this->converter = new MarkdownConverter($environment);
        }

        return $this->converter;
    }

    private static function restrict(DocumentParsedEvent $event): void
    {
        $replacements = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof Image || $node instanceof Heading) {
                $replacements[] = $node;
            }
        }

        // Innermost first, so that nested nodes are moved along with their parents.
        foreach (array_reverse($replacements) as $node) {
            if ($node instanceof Image && self::isInsideLink($node)) {
                // A link inside a link is not allowed: keep the image's text.
                foreach ($node->children() as $child) {
                    $node->insertBefore($child);
                }
                $node->detach();

                continue;
            }

            if ($node instanceof Image) {
                $replacement = new Link($node->getUrl(), null, $node->getTitle());
            } else {
                $replacement = new Paragraph();
                $strong = new Strong();
                $replacement->appendChild($strong);
            }
            self::moveChildren($node, $replacement instanceof Paragraph ? $strong : $replacement);
            $node->replaceWith($replacement);
        }
    }

    private static function isInsideLink(Node $node): bool
    {
        for ($parent = $node->parent(); null !== $parent; $parent = $parent->parent()) {
            if ($parent instanceof Link) {
                return true;
            }
        }

        return false;
    }

    private static function moveChildren(Node $from, Node $to): void
    {
        foreach ($from->children() as $child) {
            $to->appendChild($child);
        }
    }
}
