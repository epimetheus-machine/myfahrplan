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
        // injected (priority -2048), so the profiler can add its own nonces;
        // then tidy up what it added.
        return [KernelEvents::RESPONSE => [['onKernelResponse', -64], ['removeIgnoredUnsafeInline', -4096]]];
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

    /**
     * The web profiler (dev only) adds 'unsafe-inline' next to its nonces, for
     * browsers without nonces. Browsers that know nonces ignore it, and Firefox
     * warns about it, so it goes wherever a directive has a nonce.
     */
    public function removeIgnoredUnsafeInline(ResponseEvent $event): void
    {
        $headers = $event->getResponse()->headers;
        $policy = $headers->get('Content-Security-Policy');
        if (!$event->isMainRequest() || null === $policy || !str_contains($policy, "'unsafe-inline'")) {
            return;
        }

        $directives = array_map(
            static fn (string $directive): string => str_contains($directive, "'nonce-")
                ? (string) preg_replace("/\\s+'unsafe-inline'/", '', $directive)
                : $directive,
            explode(';', $policy),
        );
        $headers->set('Content-Security-Policy', implode(';', $directives));
    }
}
