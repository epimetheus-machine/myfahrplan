<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\NotificationRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_USER)]
final class NotificationController extends AbstractController
{
    /**
     * The user's latest notifications. Viewing them marks them as read; the
     * ones that were unread are highlighted this time.
     */
    #[Route('/notifications', name: 'app_notifications', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, NotificationRepository $notifications, ClockInterface $clock): Response
    {
        $latest = $notifications->findLatestByUser($user);
        $unreadIds = [];
        foreach ($latest as $notification) {
            if (!$notification->isRead()) {
                $unreadIds[] = $notification->getId()->toRfc4122();
            }
        }
        $notifications->markAllRead($user, $clock->now());

        $response = $this->render('notification/index.html.twig', [
            'notifications' => $latest,
            'unread_ids' => $unreadIds,
        ]);
        // The page changes the unread count: never show a cached copy.
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
