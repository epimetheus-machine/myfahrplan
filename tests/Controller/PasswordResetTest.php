<?php

namespace App\Tests\Controller;

use App\Account\SignedLinks;
use App\Message\SendPasswordResetEmail;
use App\Tests\AccountFactoryTrait;
use App\Tests\AccountMailTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class PasswordResetTest extends WebTestCase
{
    use AccountFactoryTrait;
    use AccountMailTrait;
    use ClockSensitiveTrait;

    private KernelBrowser $client;

    private ?string $previousDsn = null;

    protected function setUp(): void
    {
        $this->client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
    }

    protected function tearDown(): void
    {
        if (null !== $this->previousDsn) {
            $_ENV['MAILER_DSN'] = $_SERVER['MAILER_DSN'] = $this->previousDsn;
        }

        parent::tearDown();
    }

    public function testResetPassword(): void
    {
        self::createUser(verified: false);

        $this->client->request('GET', '/login');
        $this->client->clickLink('Forgot your password?');
        self::assertSelectorTextContains('h1', 'Reset your password');

        $this->client->submitForm('Send link', ['password_reset_request[email]' => ' Ada@Example.org ']);
        self::assertResponseRedirects('/login');
        self::sendQueuedAccountMails();
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', 'ada@example.org');
        self::assertEmailSubjectContains($email, 'Reset your password');
        $link = self::linkIn($email);

        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert', 'If there is an account with this address, we sent a link to it.');

        // The signature is moved into the session and out of the address bar.
        $this->client->request('GET', $link);
        self::assertResponseRedirects('/reset-password/new');
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Choose a new password for ada@example.org.');

        $this->client->submitForm('Save password', [
            'reset_password[newPassword][first]' => 'a brand new password',
            'reset_password[newPassword][second]' => 'a brand new password',
        ]);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Your password has been changed and you are logged in.');
        self::assertSelectorTextContains('#nav-drawer-title', 'Ada');

        $user = self::findUser('ada@example.org');
        self::assertNotNull($user);
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'a brand new password'));
        // The link came by e-mail, so the address is confirmed too.
        self::assertTrue($user->isEmailVerified());

        // The link works once.
        $this->client->request('GET', $link);
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('main', 'has already been used');
        $this->client->request('GET', '/reset-password/new');
        self::assertResponseStatusCodeSame(404);
    }

    public function testUnknownAddressGetsTheSameAnswer(): void
    {
        $this->client->request('GET', '/reset-password');
        $this->client->submitForm('Send link', ['password_reset_request[email]' => 'nobody@example.org']);
        self::assertResponseRedirects('/login');
        self::sendQueuedAccountMails();
        self::assertEmailCount(0);
    }

    public function testLinkExpires(): void
    {
        self::mockTime('2026-08-01 12:00:00 UTC');
        $link = self::getContainer()->get(SignedLinks::class)->resetUrl(self::createUser());

        self::mockTime('2026-08-01 13:00:01 UTC');
        $this->client->request('GET', $link);
        self::assertResponseStatusCodeSame(404);
    }

    public function testLinkStopsWorkingWhenPasswordChanges(): void
    {
        $user = self::createUser();
        $link = self::getContainer()->get(SignedLinks::class)->resetUrl($user);
        $this->client->request('GET', $link);
        self::assertResponseRedirects('/reset-password/new');

        // E.g. changed on the account page meanwhile.
        $user = self::findUser('ada@example.org');
        self::assertNotNull($user);
        $user->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'another password'));
        self::entityManager()->flush();

        $this->client->followRedirect();
        self::assertResponseStatusCodeSame(404);
    }

    public function testChoosingWithoutLink(): void
    {
        $this->client->request('GET', '/reset-password/new');
        self::assertResponseStatusCodeSame(404);
    }

    public function testRequestsAreLimited(): void
    {
        self::createUser();
        $this->client->disableReboot();

        // Per address: over the limit nothing is sent, but the answer stays the same.
        $queued = 0;
        for ($i = 1; $i <= 4; ++$i) {
            $this->client->request('GET', '/reset-password');
            $this->client->submitForm('Send link', ['password_reset_request[email]' => 'ada@example.org']);
            self::assertResponseRedirects('/login');
            // The queue is emptied between requests.
            $queued += \count(array_filter(
                $this->transport()->getSent(),
                static fn (Envelope $envelope): bool => $envelope->getMessage() instanceof SendPasswordResetEmail,
            ));
        }
        self::assertSame(3, $queued);

        // Per client: the fifth request in a row is accepted, the sixth not.
        $this->client->request('GET', '/reset-password');
        $this->client->submitForm('Send link', ['password_reset_request[email]' => 'grace@example.org']);
        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/reset-password');
        $this->client->submitForm('Send link', ['password_reset_request[email]' => 'grace@example.org']);
        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('main', 'Too many requests.');
    }

    public function testNotOfferedWithoutEmail(): void
    {
        self::ensureKernelShutdown();
        $previous = $_SERVER['MAILER_DSN'] ?? null;
        $this->previousDsn = \is_string($previous) ? $previous : 'null://null';
        $_ENV['MAILER_DSN'] = $_SERVER['MAILER_DSN'] = 'null://null';
        $client = self::createClient();

        $client->request('GET', '/login');
        self::assertSelectorNotExists('a[href="/reset-password"]');
        $client->request('GET', '/reset-password');
        self::assertResponseStatusCodeSame(404);
    }

    private function transport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }
}
