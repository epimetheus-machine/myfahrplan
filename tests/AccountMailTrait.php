<?php

namespace App\Tests;

use App\Message\SendPasswordResetEmail;
use App\Message\SendVerificationEmail;
use App\MessageHandler\AccountMailHandler;
use PHPUnit\Framework\Assert;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;

/**
 * Sends queued verification and password reset e-mails, as the worker would,
 * and reads the link from them. Call it right after the request that queued
 * them: the next request reboots the kernel, which empties the queue.
 */
trait AccountMailTrait
{
    private static function sendQueuedAccountMails(): void
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        Assert::assertInstanceOf(InMemoryTransport::class, $transport);
        $handler = self::getContainer()->get(AccountMailHandler::class);

        foreach ($transport->getSent() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof SendVerificationEmail) {
                $handler->sendVerification($message);
            } elseif ($message instanceof SendPasswordResetEmail) {
                $handler->sendPasswordReset($message);
            }
        }
        $transport->reset();
    }

    /**
     * The path and query of the button link in an e-mail.
     */
    private static function linkIn(Email $email): string
    {
        if (1 !== preg_match('/<a href="([^"]+)" style="display: inline-block/', (string) $email->getHtmlBody(), $match)) {
            Assert::fail('The e-mail contains no button link.');
        }
        $url = html_entity_decode($match[1]);
        $parts = parse_url($url);
        Assert::assertIsArray($parts);

        return ($parts['path'] ?? '').'?'.($parts['query'] ?? '');
    }
}
