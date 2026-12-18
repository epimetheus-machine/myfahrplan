<?php

namespace App\Tests\Controller;

use App\Tests\AccountFactoryTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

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
        // Staying logged in is the default: a signed cookie for 30 days.
        $cookie = $client->getCookieJar()->get('REMEMBERME');
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isHttpOnly());
        self::assertEqualsWithDelta(time() + 30 * 86400, (int) $cookie->getExpiresTime(), 60);

        // Home, and from there the conference on now or the list of conferences.
        $client->followRedirect();
        $client->followRedirect();
        self::assertSelectorTextContains('#nav-drawer-title', 'Ada');
        self::assertNotNull(self::findUser('ada@example.org')?->getLastLoginAt());
        // The theme switch, which app.js shows, starts with the system's theme.
        self::assertSelectorExists('#nav-drawer .theme-switch[hidden] input[name="theme"][value="system"][checked]');
        self::assertSelectorCount(3, '#nav-drawer input[name="theme"]');
    }

    public function testStayLoggedIn(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::createUser();
        $client->request('GET', '/login');
        $client->submitForm('Log in', ['_username' => 'ada@example.org', '_password' => self::PASSWORD]);

        // Without the session, e.g. after it expired, the cookie logs in again.
        $jar = $client->getCookieJar();
        foreach ($jar->all() as $cookie) {
            if ('REMEMBERME' !== $cookie->getName()) {
                $jar->expire($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }
        $client->request('GET', '/account');
        self::assertResponseIsSuccessful();

        // A new password ends it.
        $user = self::findUser('ada@example.org');
        self::assertNotNull($user);
        $user->setPassword('changed');
        self::entityManager()->flush();
        foreach ($jar->all() as $cookie) {
            if ('REMEMBERME' !== $cookie->getName()) {
                $jar->expire($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }
        $client->request('GET', '/account');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testLoginWithoutStayingLoggedIn(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::createUser();
        $client->request('GET', '/login');
        $form = $client->getCrawler()->selectButton('Log in')->form(['_username' => 'ada@example.org', '_password' => self::PASSWORD]);
        $rememberMe = $form['_remember_me'];
        self::assertInstanceOf(ChoiceFormField::class, $rememberMe);
        $rememberMe->untick();
        $client->submit($form);
        self::assertResponseRedirects('http://localhost/');
        self::assertNull($client->getCookieJar()->get('REMEMBERME'));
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

        $client->request('GET', '/conferences');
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
