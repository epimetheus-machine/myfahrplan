<?php

namespace App\MessageHandler;

use App\Entity\Conference;
use App\Entity\ImportTrigger;
use App\Message\ImportSchedule;
use App\Schedule\ScheduleImporter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler]
final class ImportScheduleHandler
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ScheduleImporter $importer,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(ImportSchedule $message): void
    {
        if (!Uuid::isValid($message->conferenceId)) {
            return;
        }

        $conference = $this->entityManager->find(Conference::class, Uuid::fromString($message->conferenceId));

        // Check again: the message may have waited in the queue, or been sent twice.
        if (null === $conference || !$conference->isImportDue($this->clock->now())) {
            return;
        }

        $this->importer->import($conference, ImportTrigger::Scheduled);
    }
}
