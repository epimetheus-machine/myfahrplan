<?php

namespace App\Tests\Controller\Admin;

use App\Account\InvitationManager;
use App\Entity\Invitation;
use App\Entity\InvitationStatus;
use App\Tests\AccountFactoryTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class InvitationControllerTest extends WebTestCase
{
    use AccountFactoryTrait;

    public function testAnonymousUsersAreSentToLogin(): void
    {
        $client = self::createClient();

        $client->request('GET', '/admin/invitations');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testRegularUsersAreDenied(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser());

        $client->request('GET', '/admin/invitations');
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/admin/users');
        self::assertResponseStatusCodeSame(403);
    }

    public function testCreateInvitation(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser(admin: true));

        $client->request('GET', '/conferences');
        self::assertSelectorExists('nav a[href="/admin/conferences"]');

        $client->request('GET', '/admin/invitations');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'No invitations yet.');

        $client->submitForm('Create invitation link', [
            'invitation[note]' => 'For Grace',
            'invitation[validForDays]' => '30',
        ]);
        self::assertResponseRedirects('/admin/invitations');

        $crawler = $client->followRedirect();
        $url = $crawler->filter('#invitation-url')->attr('value');
        self::assertSelectorExists('.alert button[data-copy="invitation-url"]');
        self::assertIsString($url);
        self::assertSame(1, preg_match('#^http://localhost/invite/([A-Za-z0-9_-]{43})$#', $url, $matches));
        self::assertSelectorTextContains('tbody', 'For Grace');
        self::assertSelectorTextContains('tbody', 'Open');

        $token = $matches[1] ?? null;
        self::assertNotNull($token);

        $invitation = self::getContainer()->get(InvitationManager::class)->findUsable($token);
        self::assertNotNull($invitation);
        self::assertEqualsWithDelta((new \DateTimeImmutable('+30 days'))->getTimestamp(), $invitation->getExpiresAt()->getTimestamp(), 60);

        // The link is shown only once.
        $client->request('GET', '/admin/invitations');
        self::assertSelectorNotExists('.alert input[readonly]');
    }

    public function testRevokeInvitation(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $admin = self::createUser(admin: true);
        $client->loginUser($admin);
        [$invitation] = self::createInvitation($admin);

        $client->request('GET', '/admin/invitations');
        $client->submitForm('Revoke');
        self::assertResponseRedirects('/admin/invitations');

        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'The invitation has been revoked.');
        self::assertSelectorTextContains('tbody', 'Revoked');

        $invitation = self::entityManager()->find(Invitation::class, $invitation->getId());
        self::assertSame(InvitationStatus::Revoked, $invitation?->getStatus(new \DateTimeImmutable()));
    }

    public function testRevokeRequiresCsrfToken(): void
    {
        $client = self::createClient();
        $admin = self::createUser(admin: true);
        $client->loginUser($admin);
        [$invitation] = self::createInvitation($admin);

        $client->request('POST', '/admin/invitations/'.$invitation->getId().'/revoke', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testUserList(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser(admin: true));
        self::createUser('grace@example.org', 'Grace');

        $client->request('GET', '/admin/users');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, 'tbody tr');
        self::assertSelectorTextContains('tbody', 'grace@example.org');
    }
}
