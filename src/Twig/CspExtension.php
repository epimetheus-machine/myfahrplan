<?php

namespace App\Twig;

use App\Security\ContentSecurityPolicy;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFunction;

final class CspExtension
{
    public function __construct(
        private readonly ContentSecurityPolicy $contentSecurityPolicy,
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * Returns the CSP nonce of the current request, for inline <script> tags.
     */
    #[AsTwigFunction('csp_nonce')]
    public function getNonce(): string
    {
        $request = $this->requestStack->getMainRequest();
        if (null === $request) {
            return '';
        }

        return $this->contentSecurityPolicy->getNonce($request);
    }
}
