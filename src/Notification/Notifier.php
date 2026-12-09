<?php

namespace App\Notification;

use App\Entity\Notification;
use App\Entity\NotificationType;
use App\Entity\User;
use App\Message\DeliverNotifications;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The single way notifications are sent. A stored notification is the in-app
 * channel. For the other channels (e-mail, ntfy) a delivery is queued, see
 * DeliverNotificationsHandler, so the code that detects events does not need
 * to know about them.
 *
 * Callers flush. The delivery message goes through the database transport,
 * in the caller's transaction if there is one, and waits DELIVERY_DELAY
 * seconds, so that the notifications of one import are delivered together.
 */
final class Notifier implements ResetInterface
{
    public const int DELIVERY_DELAY = 60;

    /** @var array<string, int> when a delivery was queued, by user id, in this request or message */
    private array $queued = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly NotificationRepository $notifications,
        private readonly MessageBusInterface $bus,
        private readonly ClockInterface $clock,
    ) {
    }

    public function reset(): void
    {
        $this->queued = [];
    }

    /**
     * @param array<string, mixed> $payload
     * @param string|null          $subject what the notification is about, see Notification::$subject
     */
    public function send(User $user, NotificationType $type, array $payload, ?string $subject = null): Notification
    {
        $notification = new Notification($user, $type, $payload, $subject, $this->clock->now());
        $this->entityManager->persist($notification);
        $this->queueDelivery($user);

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
            $this->queueDelivery($user);
        }
    }

    private function queueDelivery(User $user): void
    {
        // One delivery covers the notifications that exist when it runs; queue
        // another one if the earlier may already have run (long imports).
        $id = $user->getId()->toRfc4122();
        $now = $this->clock->now()->getTimestamp();
        if (isset($this->queued[$id]) && $now - $this->queued[$id] < self::DELIVERY_DELAY / 2) {
            return;
        }

        $this->queued[$id] = $now;
        $this->bus->dispatch(new DeliverNotifications($id), [new DelayStamp(self::DELIVERY_DELAY * 1000)]);
    }
}
