<?php

namespace App\Account;

use App\Entity\User;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Signature\Exception\ExpiredSignatureException;
use Symfony\Component\Security\Core\Signature\Exception\InvalidSignatureException;
use Symfony\Component\Security\Core\Signature\SignatureHasher;

/**
 * Links for e-mail verification and password reset, signed with the app
 * secret. Nothing is stored: a link becomes invalid when it expires or when
 * the user data it was signed with changes. Verifying the address invalidates
 * verification links, and a new password invalidates reset links, so each
 * link works once.
 */
final readonly class SignedLinks
{
    public const int VERIFICATION_LIFETIME = 3 * 86400;
    public const int RESET_LIFETIME = 3600;

    private SignatureHasher $verification;
    private SignatureHasher $reset;

    public function __construct(
        PropertyAccessorInterface $propertyAccessor,
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        string $secret,
        private ClockInterface $clock,
        private UrlGeneratorInterface $urlGenerator,
    ) {
        // Separate secrets, so that a link for one purpose is no use for the other.
        $this->verification = new SignatureHasher($propertyAccessor, ['emailVerifiedAt'], $secret.'|verify-email', clock: $clock);
        $this->reset = new SignatureHasher($propertyAccessor, ['password'], $secret.'|reset-password', clock: $clock);
    }

    public function verificationUrl(User $user): string
    {
        return $this->url('app_verify_email', $this->verification, $user, self::VERIFICATION_LIFETIME);
    }

    /**
     * @throws InvalidLinkException
     */
    public function checkVerification(User $user, int $expires, string $signature): void
    {
        $this->check($this->verification, $user, $expires, $signature);
    }

    public function resetUrl(User $user): string
    {
        return $this->url('app_reset_password_link', $this->reset, $user, self::RESET_LIFETIME);
    }

    /**
     * @throws InvalidLinkException
     */
    public function checkReset(User $user, int $expires, string $signature): void
    {
        $this->check($this->reset, $user, $expires, $signature);
    }

    private function url(string $route, SignatureHasher $hasher, User $user, int $lifetime): string
    {
        $expires = $this->clock->now()->getTimestamp() + $lifetime;

        return $this->urlGenerator->generate($route, [
            'id' => $user->getId()->toRfc4122(),
            'expires' => $expires,
            'signature' => $hasher->computeSignatureHash($user, $expires),
        ], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function check(SignatureHasher $hasher, User $user, int $expires, string $signature): void
    {
        try {
            $hasher->verifySignatureHash($user, $expires, $signature);
        } catch (ExpiredSignatureException|InvalidSignatureException $e) {
            throw new InvalidLinkException($e->getMessage(), previous: $e);
        }
    }
}
