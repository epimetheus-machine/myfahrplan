<?php

namespace App\Scheduler;

use App\Message\ImportSchedule;
use App\Repository\ConferenceRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/**
 * Queues an import for every conference whose refresh interval has passed.
 * Runs in the worker container.
 */
#[AsPeriodicTask(frequency: '5 minutes', jitter: 30)]
final class RefreshSchedulesTask
{
    public function __construct(
        private readonly ConferenceRepository $conferences,
        private readonly MessageBusInterface $bus,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(): void
    {
        foreach ($this->conferences->findDueForImport($this->clock->now()) as $conference) {
            $this->bus->dispatch(new ImportSchedule($conference->getId()->toRfc4122()));
        }
    }
}
