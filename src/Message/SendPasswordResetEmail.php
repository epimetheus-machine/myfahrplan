<?php

namespace App\Message;

/**
 * Sends a password reset link, if an account with this address exists. The
 * lookup happens in the worker, so the response time of the request form
 * does not tell whether there is an account.
 */
final readonly class SendPasswordResetEmail
{
    public function __construct(
        public string $email,
    ) {
    }
}
