<?php

namespace App\Message;

/**
 * Sends a link to confirm the e-mail address of a new account.
 */
final readonly class SendVerificationEmail
{
    public function __construct(
        public string $userId,
    ) {
    }
}
