<?php

namespace App\Repository;

use App\Entity\NotificationSettings;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<NotificationSettings>
 */
final class NotificationSettingsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NotificationSettings::class);
    }

    /**
     * The user's settings; new, unpersisted defaults if there are none yet.
     */
    public function findForUser(User $user): NotificationSettings
    {
        return $this->findOneBy(['user' => $user]) ?? new NotificationSettings($user);
    }
}
