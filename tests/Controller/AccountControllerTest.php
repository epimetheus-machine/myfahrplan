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

    public function testTabs(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser());

        $pages = [
            '/account' => 'Profile',
            '/account/password' => 'Password',
            '/account/calendar' => 'Calendar',
            '/account/notifications' => 'Notifications',
            '/account/data' => 'Your data',
        ];
        foreach ($pages as $path => $tab) {
            $crawler = $client->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('h1', 'Your account');
            self::assertCount(5, $crawler->filter('main .nav-underline .nav-link'));
            self::assertSelectorTextSame('main .nav-underline a[aria-current="page"]', $tab);
            self::assertSelectorExists('main .nav-underline a.active[href="'.$path.'"]');
            self::assertPageTitleContains($tab.' – Your account');
        }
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
        self::assertSelectorTextContains('nav [data-bs-toggle="menu"]', 'Ada');
    }

    public function testChangePassword(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser());

        $client->request('GET', '/account/password');
        $client->submitForm('Change password', [
            'password[currentPassword]' => self::PASSWORD,
            'password[newPassword][first]' => 'a much better password',
            'password[newPassword][second]' => 'a much better password',
        ]);
        self::assertResponseRedirects('/account/password');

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

        $client->request('GET', '/account/password');
        $client->submitForm('Change password', [
            'password[currentPassword]' => 'not my password',
            'password[newPassword][first]' => 'a much better password',
            'password[newPassword][second]' => 'a much better password',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'This is not your current password.');
    }
}
