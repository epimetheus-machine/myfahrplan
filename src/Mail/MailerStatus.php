<?php

namespace App\Mail;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Whether this instance sends e-mails at all. MAILER_DSN=null://null (the
 * default) discards them, so features that need e-mail are not offered.
 */
final readonly class MailerStatus
{
    public function __construct(
        #[Autowire('%env(MAILER_DSN)%')]
        private string $dsn,
    ) {
    }

    public function isEnabled(): bool
    {
        return !str_starts_with($this->dsn, 'null://');
    }
}
