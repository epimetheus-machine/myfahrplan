<?php

namespace App\EventSubscriber;

use App\Security\ContentSecurityPolicy;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Adds security-related headers to every main response.
 */
final class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ContentSecurityPolicy $contentSecurityPolicy,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Run after most listeners, but before the web profiler toolbar is
        // injected (priority -128), so the profiler can add its own nonces.
        return [KernelEvents::RESPONSE => ['onKernelResponse', -64]];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $headers = $event->getResponse()->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'same-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $headers->set('X-Frame-Options', 'DENY');
        // Browsers keep to HTTPS for a year. Not for local development, where
        // it would stick to localhost.
        if ($request->isSecure() && !\in_array($request->getHost(), ['localhost', '127.0.0.1', '::1'], true)) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // The profiler pages of the dev environment bring their own inline code.
        if (str_starts_with($request->getPathInfo(), '/_profiler') || str_starts_with($request->getPathInfo(), '/_wdt')) {
            return;
        }

        if (!$headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->contentSecurityPolicy->buildHeader($request));
        }
    }
}
