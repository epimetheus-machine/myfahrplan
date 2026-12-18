<?php

namespace App\Tests\Controller;

use App\Account\InvitationManager;
use App\Entity\Invitation;
use App\Entity\InvitationStatus;
use App\Tests\AccountFactoryTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RegistrationControllerTest extends WebTestCase
{
    use AccountFactoryTrait;

    private ?string $previousMode = null;

    protected function tearDown(): void
    {
        if (null !== $this->previousMode) {
            $_ENV['REGISTRATION_MODE'] = $_SERVER['REGISTRATION_MODE'] = $this->previousMode;
        }

        parent::tearDown();
    }

    public function testRegisterWithInvitation(): void
    {
        $client = $this->createBrowser();
        [$invitation, $token] = self::createInvitation();

        $client->request('GET', '/invite/'.$token);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Create your account');

        $client->submitForm('Create account', $this->formData());
        self::assertResponseRedirects('/');

        $client->followRedirect();
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Your account has been created.');
        self::assertSelectorTextContains('#nav-drawer-title', 'Grace');

        $user = self::findUser('grace@example.org');
        self::assertNotNull($user);
        self::assertFalse($user->isAdmin());

        $invitation = self::entityManager()->find(Invitation::class, $invitation->getId());
        self::assertNotNull($invitation);
        self::assertSame(InvitationStatus::Used, $invitation->getStatus(new \DateTimeImmutable()));
        self::assertSame($user->getId()->toRfc4122(), $invitation->getUsedBy()?->getId()->toRfc4122());
    }

    public function testInvitationCanOnlyBeUsedOnce(): void
    {
        $client = $this->createBrowser();
        [, $token] = self::createInvitation();

        $client->request('GET', '/invite/'.$token);
        $client->submitForm('Create account', $this->formData());
        self::assertResponseRedirects('/');

        $client->getCookieJar()->clear();
        $client->request('GET', '/invite/'.$token);
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Invitation not valid');
    }

    public function testExpiredInvitationIsRejected(): void
    {
        $client = $this->createBrowser();
        $token = 'expired-token-0123456789abcdef';
        $invitation = new Invitation(InvitationManager::hashToken($token), null, new \DateTimeImmutable('-10 days'), new \DateTimeImmutable('-3 days'));
        self::entityManager()->persist($invitation);
        self::entityManager()->flush();

        $client->request('GET', '/invite/'.$token);
        self::assertResponseStatusCodeSame(404);
    }

    public function testRevokedInvitationIsRejected(): void
    {
        $client = $this->createBrowser();
        [$invitation, $token] = self::createInvitation();
        $invitation->revoke(new \DateTimeImmutable());
        self::entityManager()->flush();

        $client->request('GET', '/invite/'.$token);
        self::assertResponseStatusCodeSame(404);
    }

    public function testUnknownInvitationIsRejected(): void
    {
        $client = $this->createBrowser();

        $client->request('GET', '/invite/'.str_repeat('a', 43));
        self::assertResponseStatusCodeSame(404);
    }

    public function testPasswordsMustMatch(): void
    {
        $client = $this->createBrowser();
        [, $token] = self::createInvitation();

        $client->request('GET', '/invite/'.$token);
        $client->submitForm('Create account', $this->formData(['registration[plainPassword][second]' => 'something else entirely']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'The passwords do not match.');
        self::assertNull(self::findUser('grace@example.org'));
    }

    public function testEmailMustBeUnique(): void
    {
        $client = $this->createBrowser();
        self::createUser('grace@example.org');
        [, $token] = self::createInvitation();

        $client->request('GET', '/invite/'.$token);
        $client->submitForm('Create account', $this->formData(['registration[email]' => 'Grace@Example.org']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'An account with this email address already exists.');
    }

    public function testOpenRegistrationIsDisabledByDefault(): void
    {
        $client = $this->createBrowser();

        $client->request('GET', '/register');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/');
        self::assertSelectorNotExists('nav a[href="/register"]');
    }

    public function testOpenRegistration(): void
    {
        $client = $this->createBrowser('open');

        $client->request('GET', '/');
        self::assertSelectorExists('nav a[href="/register"]');

        $client->request('GET', '/register');
        self::assertResponseIsSuccessful();

        $client->submitForm('Create account', $this->formData());
        self::assertResponseRedirects('/');
        self::assertNotNull(self::findUser('grace@example.org'));
    }

    public function testClosedRegistrationRejectsInvitations(): void
    {
        $client = $this->createBrowser('closed');
        [, $token] = self::createInvitation();

        $client->request('GET', '/invite/'.$token);
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/register');
        self::assertResponseStatusCodeSame(404);
    }

    private function createBrowser(?string $registrationMode = null): KernelBrowser
    {
        if (null !== $registrationMode) {
            $previous = $_SERVER['REGISTRATION_MODE'] ?? null;
            $this->previousMode = \is_string($previous) ? $previous : 'invite';
            $_ENV['REGISTRATION_MODE'] = $_SERVER['REGISTRATION_MODE'] = $registrationMode;
        }

        return self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function formData(array $overrides = []): array
    {
        return array_merge([
            'registration[email]' => 'grace@example.org',
            'registration[displayName]' => 'Grace',
            'registration[plainPassword][first]' => self::PASSWORD,
            'registration[plainPassword][second]' => self::PASSWORD,
        ], $overrides);
    }
}
