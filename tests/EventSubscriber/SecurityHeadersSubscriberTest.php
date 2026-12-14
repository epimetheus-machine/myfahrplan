<?php

namespace App\Tests\EventSubscriber;

use App\EventSubscriber\SecurityHeadersSubscriber;
use App\Security\ContentSecurityPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class SecurityHeadersSubscriberTest extends TestCase
{
    public function testRemovesUnsafeInlineNextToNonces(): void
    {
        // As the web profiler leaves it in the dev environment.
        $policy = "default-src 'self'; script-src 'self' 'nonce-ours' 'unsafe-inline' 'nonce-profiler'; style-src 'self' 'unsafe-inline'; img-src 'self' data:";

        self::assertSame(
            "default-src 'self'; script-src 'self' 'nonce-ours' 'nonce-profiler'; style-src 'self' 'unsafe-inline'; img-src 'self' data:",
            $this->tidy($policy),
        );
        self::assertSame("default-src 'self'", $this->tidy("default-src 'self'"));
    }

    private function tidy(string $policy): ?string
    {
        $response = new Response();
        $response->headers->set('Content-Security-Policy', $policy);
        $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), new Request(), HttpKernelInterface::MAIN_REQUEST, $response);
        (new SecurityHeadersSubscriber(new ContentSecurityPolicy()))->removeIgnoredUnsafeInline($event);

        return $response->headers->get('Content-Security-Policy');
    }
}
