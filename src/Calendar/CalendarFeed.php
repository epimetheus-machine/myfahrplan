<?php

namespace App\Calendar;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Manages the secret token in a user's calendar feed URL. Only a hash of the
 * token is stored, so the URL can only be shown right after it was created.
 */
final readonly class CalendarFeed
{
    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Creates a new token, which replaces the previous one, and returns it.
     */
    public function rotate(User $user): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $user->setCalendarTokenHash(self::hash($token));
        $this->entityManager->flush();

        return $token;
    }

    public function disable(User $user): void
    {
        $user->setCalendarTokenHash(null);
        $this->entityManager->flush();
    }

    public function findUser(string $token): ?User
    {
        return $this->users->findOneByCalendarTokenHash(self::hash($token));
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
