<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * Builds the Content-Security-Policy for HTML responses.
 *
 * The policy allows only same-origin resources. Inline scripts and style
 * elements are allowed only with a per-request nonce (needed for the import
 * map rendered by AssetMapper, and for the positions on the timeline). Style
 * attributes stay forbidden. The nonce is stored as a request attribute, so the service
 * itself is stateless and safe in FrankenPHP worker mode.
 */
final class ContentSecurityPolicy
{
    private const string NONCE_ATTRIBUTE = '_csp_nonce';

    public function getNonce(Request $request): string
    {
        $nonce = $request->attributes->get(self::NONCE_ATTRIBUTE);

        if (!\is_string($nonce)) {
            $nonce = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
            $request->attributes->set(self::NONCE_ATTRIBUTE, $nonce);
        }

        return $nonce;
    }

    public function hasNonce(Request $request): bool
    {
        return $request->attributes->has(self::NONCE_ATTRIBUTE);
    }

    public function buildHeader(Request $request): string
    {
        $scriptSrc = ["'self'"];
        $styleSrc = ["'self'"];
        if ($this->hasNonce($request)) {
            $nonce = \sprintf("'nonce-%s'", $this->getNonce($request));
            $scriptSrc[] = $nonce;
            $styleSrc[] = $nonce;
        }

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => $scriptSrc,
            'style-src' => $styleSrc,
            'img-src' => ["'self'", 'data:'],
            'font-src' => ["'self'"],
            'connect-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        $parts = [];
        foreach ($directives as $name => $values) {
            $parts[] = $name.' '.implode(' ', $values);
        }

        return implode('; ', $parts);
    }
}
