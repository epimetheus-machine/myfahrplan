<?php

namespace App\Tests\Controller;

use App\Tests\AccountFactoryTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SecurityControllerTest extends WebTestCase
{
    use AccountFactoryTrait;

    public function testLoginWithValidCredentials(): void
    {
        // Stateless CSRF protection checks the Origin header of the request.
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::createUser();

        $client->request('GET', '/login');
        self::assertResponseIsSuccessful();

        $client->submitForm('Log in', ['_username' => 'ADA@example.org ', '_password' => self::PASSWORD]);
        self::assertResponseRedirects('http://localhost/');

        $client->followRedirect();
        self::assertSelectorTextContains('#nav-drawer-title', 'Ada');
        self::assertNotNull(self::findUser('ada@example.org')?->getLastLoginAt());
        // The theme switch, which app.js shows, starts with the system's theme.
        self::assertSelectorExists('#nav-drawer .theme-switch[hidden] input[name="theme"][value="system"][checked]');
        self::assertSelectorCount(3, '#nav-drawer input[name="theme"]');
    }

    public function testLoginWithWrongPassword(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::createUser();

        $client->request('GET', '/login');
        $client->submitForm('Log in', ['_username' => 'ada@example.org', '_password' => 'wrong password']);
        self::assertResponseRedirects('/login');

        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Invalid credentials.');
        self::assertInputValueSame('_username', 'ada@example.org');
    }

    public function testLoginIsRejectedFromAnotherOrigin(): void
    {
        // A form on another site that posts to the login page.
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_REFERER' => 'https://evil.example/form']);
        self::createUser();

        $client->request('POST', '/login', ['_username' => 'ada@example.org', '_password' => self::PASSWORD, '_csrf_token' => 'csrf-token']);
        self::assertResponseRedirects('/login');

        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Invalid CSRF token.');
        self::assertNull(self::findUser('ada@example.org')?->getLastLoginAt());
    }

    public function testLogout(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser());

        $client->request('GET', '/');
        $client->submitForm('Log out');
        self::assertResponseRedirects('http://localhost/');

        $client->followRedirect();
        self::assertSelectorExists('nav a[href="/login"]');
        self::assertSelectorNotExists('#nav-drawer');
    }

    public function testLoggedInUserIsRedirectedFromLoginPage(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser());

        $client->request('GET', '/login');
        self::assertResponseRedirects('/');
    }
}
