<?php

namespace App\Twig;

use App\Entity\User;
use App\Repository\NotificationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

final class NotificationExtension
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly Security $security,
    ) {
    }

    /**
     * The number of unread notifications of the logged-in user, for the badge
     * in the navigation.
     */
    #[AsTwigFunction('unread_notification_count')]
    public function countUnread(): int
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->notifications->countUnread($user) : 0;
    }
}
