<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeControllerTest extends WebTestCase
{
    public function testHomePageRenders(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Plan your conference visit');
        self::assertSelectorExists('footer a[href="https://github.com/epimetheus-machine/myfahrplan"]');
    }

    public function testPageLoadsNoExternalResources(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $urls = array_merge(
            $crawler->filter('script[src]')->extract(['src']),
            $crawler->filter('link[href]')->extract(['href']),
        );

        self::assertNotEmpty($urls);
        foreach ($urls as $url) {
            self::assertStringStartsWith('/', $url, \sprintf('"%s" is not a local resource.', $url));
            self::assertStringStartsNotWith('//', $url, \sprintf('"%s" is not a local resource.', $url));
        }
    }

    public function testImportmapNeedsNoDataUrls(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        // The CSP blocks data: scripts: one in the importmap (e.g. for a CSS
        // import) would stop app.js, and with it htmx and Bootstrap, from loading.
        $importmap = $crawler->filter('script[type="importmap"]')->text();
        self::assertStringContainsString('"htmx.org"', $importmap);
        self::assertStringNotContainsString('data:', $importmap);
        self::assertSelectorExists('link[rel="stylesheet"][href^="/assets/styles/app"]');
    }

    public function testSecurityHeadersAreSet(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        $response = $client->getResponse();
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        self::assertStringContainsString("default-src 'self'", $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        // One nonce, the same for scripts and style elements, and nothing else inline.
        self::assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9_-]+)'; style-src 'self' 'nonce-\\1';/", $csp);
        self::assertStringNotContainsString("'unsafe-inline'", $csp);
        // Plain HTTP and local development get no HSTS.
        self::assertResponseNotHasHeader('Strict-Transport-Security');
        $client->request('GET', 'https://localhost/');
        self::assertResponseNotHasHeader('Strict-Transport-Security');
    }

    public function testHttpsIsEnforcedByBrowsers(): void
    {
        $client = static::createClient();
        $client->request('GET', 'https://fahrplan.example.org/');

        self::assertResponseHeaderSame('Strict-Transport-Security', 'max-age=31536000');
    }

    public function testInlineScriptsCarryTheCspNonce(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $csp = (string) $client->getResponse()->headers->get('Content-Security-Policy');
        self::assertSame(1, preg_match("/'nonce-([A-Za-z0-9_-]+)'/", $csp, $matches));
        $nonce = $matches[1] ?? null;
        self::assertNotNull($nonce);

        $inlineScripts = $crawler->filter('script:not([src])');
        self::assertGreaterThan(0, $inlineScripts->count());
        foreach ($inlineScripts as $script) {
            self::assertInstanceOf(\DOMElement::class, $script);
            self::assertSame($nonce, $script->getAttribute('nonce'));
        }
    }
}
