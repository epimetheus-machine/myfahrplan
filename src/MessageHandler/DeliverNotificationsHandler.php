<?php

namespace App\MessageHandler;

use App\Entity\Notification;
use App\Entity\User;
use App\Message\DeliverNotifications;
use App\Notification\Channel\DeliveryChannel;
use App\Notification\Channel\DeliveryFailedException;
use App\Repository\NotificationRepository;
use App\Repository\NotificationSettingsRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

/**
 * Hands a user's pending notifications to the channels they chose.
 *
 * Notifications that were read in the app meanwhile are skipped. Each
 * notification is delivered at most once (again after it changed): a failed
 * channel is logged, not retried, so that the other channels do not get
 * duplicates.
 */
#[AsMessageHandler]
final readonly class DeliverNotificationsHandler
{
    /** Older pending notifications are not delivered any more. */
    public const string MAX_AGE = '-1 day';

    /**
     * @param iterable<DeliveryChannel> $channels
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private NotificationRepository $notifications,
        private NotificationSettingsRepository $settings,
        #[AutowireIterator(DeliveryChannel::class)]
        private iterable $channels,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(DeliverNotifications $message): void
    {
        $user = Uuid::isValid($message->userId) ? $this->entityManager->find(User::class, Uuid::fromString($message->userId)) : null;
        if (null === $user) {
            return;
        }

        $now = $this->clock->now();
        $pending = $this->notifications->findUndelivered($user, $now->modify(self::MAX_AGE));
        if ([] === $pending) {
            return;
        }

        $settings = $this->settings->findForUser($user);
        foreach ($this->channels as $channel) {
            $wanted = array_values(array_filter(
                $pending,
                static fn (Notification $notification): bool => !$notification->isRead() && $settings->wants($channel->channel(), $notification->getType()),
            ));
            if ([] === $wanted) {
                continue;
            }

            try {
                $channel->deliver($settings, $wanted);
            } catch (DeliveryFailedException $e) {
                $this->logger->warning('Delivering notifications to {user} by {channel} failed: {error}', [
                    'user' => $user->getId()->toRfc4122(),
                    'channel' => $channel->channel()->value,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        foreach ($pending as $notification) {
            $notification->markDelivered($now);
        }
        $this->entityManager->flush();
    }
}
