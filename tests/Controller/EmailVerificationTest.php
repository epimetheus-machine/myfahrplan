<?php

namespace App\Tests\Controller;

use App\Account\SignedLinks;
use App\Entity\NotificationChannel;
use App\Entity\NotificationSettings;
use App\Entity\NotificationType;
use App\Tests\AccountFactoryTrait;
use App\Tests\AccountMailTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;

final class EmailVerificationTest extends WebTestCase
{
    use AccountFactoryTrait;
    use AccountMailTrait;
    use ClockSensitiveTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
    }

    public function testRegistrationSendsConfirmationLink(): void
    {
        [, $token] = self::createInvitation();
        $this->client->request('GET', '/invite/'.$token);
        $this->client->submitForm('Create account', [
            'registration[email]' => 'grace@example.org',
            'registration[displayName]' => 'Grace',
            'registration[plainPassword][first]' => 'correct horse battery',
            'registration[plainPassword][second]' => 'correct horse battery',
        ]);
        self::assertResponseRedirects('/');
        self::assertFalse(self::findUser('grace@example.org')?->isEmailVerified());

        self::sendQueuedAccountMails();
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', 'grace@example.org');
        self::assertEmailSubjectContains($email, 'Confirm your e-mail address');
        $link = self::linkIn($email);

        $this->client->followRedirect();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert', 'We sent you an e-mail to confirm your address.');

        // Works without being logged in, e.g. on another device.
        $this->client->request('POST', '/logout', ['_csrf_token' => 'logout']);
        $this->client->request('GET', $link);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Thank you! grace@example.org is confirmed.');
        self::assertTrue(self::findUser('grace@example.org')?->isEmailVerified());

        $this->client->request('GET', $link);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'is already confirmed');
    }

    public function testInvalidAndExpiredLinks(): void
    {
        self::mockTime('2026-08-01 12:00:00 UTC');
        $user = self::createUser(verified: false);
        $link = self::getContainer()->get(SignedLinks::class)->verificationUrl($user);

        $this->client->request('GET', str_replace('signature=', 'signature=x', $link));
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('main', 'invalid or has expired');

        // A verification link is no reset link.
        $this->client->request('GET', str_replace('/verify-email/', '/reset-password/', $link));
        self::assertResponseStatusCodeSame(404);

        self::mockTime('2026-08-04 12:00:01 UTC');
        $this->client->request('GET', $link);
        self::assertResponseStatusCodeSame(404);
        self::assertFalse(self::findUser('ada@example.org')?->isEmailVerified());
    }

    public function testUnconfirmedAddressGetsNoNotificationEmails(): void
    {
        $user = self::createUser(verified: false);
        $settings = new NotificationSettings($user);
        $settings->setTypes(NotificationChannel::Email, [NotificationType::AddedToGroup]);
        self::entityManager()->persist($settings);
        self::entityManager()->flush();

        self::assertFalse($settings->wants(NotificationChannel::Email, NotificationType::AddedToGroup));
        $user->markEmailVerified(new \DateTimeImmutable());
        self::assertTrue($settings->wants(NotificationChannel::Email, NotificationType::AddedToGroup));
    }

    public function testResendFromAccountPage(): void
    {
        $user = self::createUser(verified: false);
        $this->client->loginUser($user);
        $this->client->disableReboot();

        $this->client->request('GET', '/account/notifications');
        self::assertSelectorTextContains('#notifications', 'once you have confirmed your address');
        // No test e-mail before the address is confirmed.
        self::assertSelectorNotExists('#notifications button:contains("Send a test e-mail")');

        $this->client->request('GET', '/account');
        self::assertSelectorTextContains('#verify-email', 'not confirmed yet');

        for ($i = 1; $i <= 3; ++$i) {
            $this->client->submitForm('Send the confirmation e-mail again');
            self::assertResponseRedirects('/account');
            self::sendQueuedAccountMails();
            self::assertEmailCount($i);
            $this->client->followRedirect();
            self::assertSelectorTextContains('.alert', 'We sent a confirmation link to ada@example.org.');
        }

        $this->client->submitForm('Send the confirmation e-mail again');
        self::sendQueuedAccountMails();
        // The e-mails are collected over the whole test.
        self::assertEmailCount(3);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Please wait a while');
    }

    public function testResendNeedsCsrfToken(): void
    {
        $this->client->loginUser(self::createUser(verified: false));
        $this->client->request('POST', '/account/verify-email');
        self::assertResponseStatusCodeSame(403);
    }

    public function testConfirmedUsersSeeNoNotice(): void
    {
        $this->client->loginUser(self::createUser());
        $this->client->request('GET', '/account');
        self::assertSelectorNotExists('#verify-email');
    }
}
