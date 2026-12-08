<?php

namespace App\Account;

use App\Entity\Group;
use App\Entity\Invitation;
use App\Entity\User;
use App\Repository\InvitationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final class InvitationManager
{
    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Creates an invitation and returns it with its token. The token is not
     * stored and cannot be retrieved later.
     *
     * @param iterable<Group> $groups the new user joins these groups
     *
     * @return array{Invitation, string}
     */
    public function create(?User $createdBy, int $validForDays, ?string $note = null, iterable $groups = []): array
    {
        if ($validForDays < 1) {
            throw new \InvalidArgumentException('An invitation must be valid for at least one day.');
        }

        $token = self::generateToken();
        $now = $this->clock->now();
        $invitation = new Invitation(self::hashToken($token), $createdBy, $now, $now->modify(\sprintf('+%d days', $validForDays)), $note, $groups);

        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return [$invitation, $token];
    }

    /**
     * Returns the invitation for a token if it can still be used.
     */
    public function findUsable(string $token): ?Invitation
    {
        $invitation = $this->invitations->findOneByTokenHash(self::hashToken($token));

        return null !== $invitation && $invitation->isUsable($this->clock->now()) ? $invitation : null;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private static function generateToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
