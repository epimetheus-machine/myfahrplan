<?php

namespace App\Notification;

/**
 * A notification as plain text, for push messages and e-mail subjects.
 */
final readonly class NotificationText
{
    /**
     * @param list<string> $lines
     */
    public function __construct(
        public string $title,
        public array $lines,
        public string $url,
        public bool $important = false,
    ) {
    }

    public function body(): string
    {
        return implode("\n", $this->lines);
    }
}
