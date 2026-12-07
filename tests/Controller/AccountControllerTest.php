<?php

namespace App\Tests\Controller;

use App\Tests\AccountFactoryTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AccountControllerTest extends WebTestCase
{
    use AccountFactoryTrait;

    public function testAnonymousUsersAreSentToLogin(): void
    {
        $client = self::createClient();

        $client->request('GET', '/account');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testChangeDisplayName(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser());

        $client->request('GET', '/account');
        self::assertResponseIsSuccessful();

        $client->submitForm('Save profile', ['profile[displayName]' => 'Ada L.']);
        self::assertResponseRedirects('/account');

        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Your profile has been saved.');
        self::assertSame('Ada L.', self::findUser('ada@example.org')?->getDisplayName());
    }

    public function testInvalidDisplayNameIsNotShown(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser());

        $client->request('GET', '/account');
        $client->submitForm('Save profile', ['profile[displayName]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('nav a[href="/account"]', 'Ada');
    }

    public function testChangePassword(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser());

        $client->request('GET', '/account');
        $client->submitForm('Change password', [
            'password[currentPassword]' => self::PASSWORD,
            'password[newPassword][first]' => 'a much better password',
            'password[newPassword][second]' => 'a much better password',
        ]);
        self::assertResponseRedirects('/account');

        // The user stays logged in with the new password hash.
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert', 'Your password has been changed.');

        $user = self::findUser('ada@example.org');
        self::assertNotNull($user);
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'a much better password'));
    }

    public function testChangePasswordRequiresCurrentPassword(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser());

        $client->request('GET', '/account');
        $client->submitForm('Change password', [
            'password[currentPassword]' => 'not my password',
            'password[newPassword][first]' => 'a much better password',
            'password[newPassword][second]' => 'a much better password',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'This is not your current password.');
    }
}
