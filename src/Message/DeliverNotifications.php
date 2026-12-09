<?php

namespace App\Message;

/**
 * Hands a user's new notifications to e-mail and ntfy. Sent with a delay, so
 * that the notifications of one import arrive together.
 */
final readonly class DeliverNotifications
{
    public function __construct(
        public string $userId,
    ) {
    }
}
