<?php

namespace App\Twig;

use App\Text\MarkdownRenderer;
use Twig\Attribute\AsTwigFilter;

final class MarkdownExtension
{
    public function __construct(
        private readonly MarkdownRenderer $renderer,
    ) {
    }

    /**
     * Renders Markdown from schedules and users, see MarkdownRenderer.
     */
    #[AsTwigFilter('markdown', isSafe: ['html'])]
    public function toHtml(?string $markdown): string
    {
        return $this->renderer->toHtml($markdown ?? '');
    }
}
