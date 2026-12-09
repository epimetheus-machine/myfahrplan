<?php

namespace App\Account;

use App\Entity\GroupMembership;
use App\Entity\Invitation;
use App\Entity\User;
use App\Form\Model\RegistrationData;
use App\Repository\UserRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Creates user accounts, from the registration form or the console.
 */
final class Registrar
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ClockInterface $clock,
    ) {
    }

    public function isEmailTaken(string $email): bool
    {
        return null !== $this->users->findOneByEmail($email);
    }

    /**
     * @param bool $verified whether the e-mail address is known to be the user's, e.g. when an admin creates the account
     *
     * @throws EmailAlreadyTakenException
     * @throws InvitationNotUsableException
     */
    public function register(RegistrationData $data, ?Invitation $invitation = null, bool $admin = false, bool $verified = false): User
    {
        // Not wrapInTransaction(): it closes the entity manager on any
        // exception, including the expected ones below.
        $this->entityManager->beginTransaction();
        try {
            $user = $this->createUser($data, $invitation, $admin, $verified);
            $this->entityManager->commit();
        } catch (\Throwable $e) {
            $this->entityManager->rollback();

            throw $e;
        }

        return $user;
    }

    private function createUser(RegistrationData $data, ?Invitation $invitation, bool $admin, bool $verified): User
    {
        $now = $this->clock->now();

        if (null !== $invitation) {
            // Lock the invitation, so it cannot be used twice concurrently.
            $this->entityManager->lock($invitation, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($invitation);
            if (!$invitation->isUsable($now)) {
                throw new InvitationNotUsableException();
            }
        }

        if ($this->isEmailTaken($data->email)) {
            throw new EmailAlreadyTakenException();
        }

        $user = new User($data->email, $data->displayName, $now);
        $user->setPassword($this->passwordHasher->hashPassword($user, $data->plainPassword));
        $user->setAdmin($admin);
        if ($verified) {
            $user->markEmailVerified($now);
        }
        $this->entityManager->persist($user);

        if (null !== $invitation) {
            $invitation->markUsed($user, $now);
            foreach ($invitation->getGroups() as $group) {
                $this->entityManager->persist(new GroupMembership($group, $user, $now));
            }
        }

        $this->entityManager->flush();

        return $user;
    }
}
