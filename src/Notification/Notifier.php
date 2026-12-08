<?php

namespace App\Notification;

use App\Entity\Notification;
use App\Entity\NotificationType;
use App\Entity\User;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The single way notifications are sent. A stored notification is the in-app
 * channel; further channels (e-mail, ntfy) will be added here, so the code
 * that detects events does not need to know about them.
 *
 * Callers flush.
 */
final readonly class Notifier
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private NotificationRepository $notifications,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     * @param string|null          $subject what the notification is about, see Notification::$subject
     */
    public function send(User $user, NotificationType $type, array $payload, ?string $subject = null): Notification
    {
        $notification = new Notification($user, $type, $payload, $subject, $this->clock->now());
        $this->entityManager->persist($notification);

        return $notification;
    }

    /**
     * Sends a notification unless the user already got one about the subject.
     *
     * @param array<string, mixed> $payload
     */
    public function sendOnce(User $user, NotificationType $type, array $payload, string $subject): ?Notification
    {
        if ($this->notifications->existsBySubject($user, $subject)) {
            return null;
        }

        return $this->send($user, $type, $payload, $subject);
    }

    /**
     * Updates the user's unread notification about the subject, or sends a new
     * one, so that repeated events do not pile up. $payload gets the payload
     * of the unread notification, if any, and returns the new one; null
     * removes the notification.
     *
     * @param \Closure(array<string, mixed>|null): (array<string, mixed>|null) $payload
     */
    public function sendOrUpdate(User $user, NotificationType $type, string $subject, \Closure $payload): void
    {
        $unread = $this->notifications->findUnreadBySubject($user, $subject);
        if (null !== $unread && $unread->getType() !== $type) {
            $unread = null;
        }

        $new = $payload($unread?->getPayload());
        if (null === $unread) {
            if (null !== $new) {
                $this->send($user, $type, $new, $subject);
            }
        } elseif (null === $new) {
            $this->entityManager->remove($unread);
        } else {
            $unread->replacePayload($new, $this->clock->now());
        }
    }
}
