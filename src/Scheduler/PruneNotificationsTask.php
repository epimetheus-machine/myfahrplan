<?php

namespace App\Scheduler;

use App\Repository\NotificationRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/**
 * Deletes read notifications after 90 days. Runs in the worker container.
 */
#[AsPeriodicTask(frequency: '1 day', jitter: 600)]
final class PruneNotificationsTask
{
    public const string KEEP_READ = '-90 days';

    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(): void
    {
        $this->notifications->deleteReadBefore($this->clock->now()->modify(self::KEEP_READ));
    }
}
