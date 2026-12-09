<?php

namespace App\Tests;

use App\Account\InvitationManager;
use App\Account\Registrar;
use App\Entity\Invitation;
use App\Entity\User;
use App\Form\Model\RegistrationData;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates users and invitations for tests. Use it in a KernelTestCase or
 * WebTestCase after the kernel or client has been created.
 */
trait AccountFactoryTrait
{
    private const string PASSWORD = 'correct horse battery';

    private static function createUser(string $email = 'ada@example.org', string $displayName = 'Ada', bool $admin = false, string $password = self::PASSWORD, bool $verified = true): User
    {
        $data = new RegistrationData();
        $data->email = $email;
        $data->displayName = $displayName;
        $data->plainPassword = $password;

        return self::getContainer()->get(Registrar::class)->register($data, null, $admin, $verified);
    }

    /**
     * @return array{Invitation, string}
     */
    private static function createInvitation(?User $createdBy = null, int $validForDays = 7): array
    {
        return self::getContainer()->get(InvitationManager::class)->create($createdBy, $validForDays);
    }

    private static function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private static function findUser(string $email): ?User
    {
        return self::entityManager()->getRepository(User::class)->findOneBy(['email' => $email]);
    }
}
