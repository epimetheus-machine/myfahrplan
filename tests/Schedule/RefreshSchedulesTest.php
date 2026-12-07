<?php

namespace App\Tests\Schedule;

use App\Entity\Conference;
use App\Entity\ImportTrigger;
use App\Entity\ScheduleImport;
use App\Message\ImportSchedule;
use App\MessageHandler\ImportScheduleHandler;
use App\Schedule\ScheduleImporter;
use App\Scheduler\RefreshSchedulesTask;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class RefreshSchedulesTest extends KernelTestCase
{
    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testQueuesDueConferencesAndImportsThem(): void
    {
        $due = $this->createConference(60, 'due');
        $due->recordImportAttempt(new \DateTimeImmutable('-61 minutes'));
        $recent = $this->createConference(60, 'recent');
        $manual = $this->createConference(null, 'manual');
        $manual->recordImportAttempt(new \DateTimeImmutable('-2 days'));
        $inactive = $this->createConference(15, 'inactive');
        $inactive->recordImportAttempt(new \DateTimeImmutable('-2 days'));
        $inactive->setActive(false);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::getContainer()->get(RefreshSchedulesTask::class)();

        /** @var InMemoryTransport $transport */
        $transport = self::getContainer()->get('messenger.transport.async');
        $sent = $transport->getSent();
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(ImportSchedule::class, $message);
        self::assertSame($due->getId()->toRfc4122(), $message->conferenceId);
        self::assertNotSame($recent->getId()->toRfc4122(), $message->conferenceId);

        ScheduleServer::queueFixture('example.xml', ['Opening Ceremony' => 'Grand Opening']);
        $handler = self::getContainer()->get(ImportScheduleHandler::class);
        $handler($message);
        // A duplicate message does nothing: the import is no longer due.
        $handler($message);

        $imports = self::getContainer()->get(EntityManagerInterface::class)->getRepository(ScheduleImport::class)->findBy(['conference' => $due, 'trigger' => ImportTrigger::Scheduled]);
        self::assertCount(1, $imports);
        self::assertSame(1, $imports[0]->getStat('updated'));
    }

    private function createConference(?int $refreshInterval, string $slug): Conference
    {
        ScheduleServer::queueFixture('example.xml');

        return self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL.'?'.$slug, $refreshInterval, slug: $slug);
    }
}
