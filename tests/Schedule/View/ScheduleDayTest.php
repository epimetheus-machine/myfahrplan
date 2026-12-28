<?php

namespace App\Tests\Schedule\View;

use App\Schedule\ScheduleImporter;
use App\Schedule\View\ScheduleDay;
use App\Schedule\View\ScheduleFilter;
use App\Schedule\View\ScheduleViewBuilder;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ScheduleDayTest extends KernelTestCase
{
    use AccountFactoryTrait;

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testNextRowMovesWhenTalksStart(): void
    {
        // Opening Ceremony 10:00–10:30, Mapping the Rails 11:00–12:00.
        $day = $this->day();

        self::assertNull($this->nextRow($day, '09:59'));
        self::assertSame(1, $this->nextRow($day, '10:00'));
        self::assertSame(1, $this->nextRow($day, '10:59'));
        // After the last talk's row, until it ends.
        self::assertSame(2, $this->nextRow($day, '11:00'));
        self::assertSame(2, $this->nextRow($day, '11:59'));
        self::assertNull($this->nextRow($day, '12:00'));
    }

    public function testALongTalkDoesNotHoldUpTheNextRow(): void
    {
        // The opening lasts until 18:00, long after the talk that starts next.
        $day = $this->day(['<duration>00:30</duration>' => '<duration>08:00</duration>']);

        self::assertSame(1, $this->nextRow($day, '10:45'));
        self::assertSame(2, $this->nextRow($day, '11:00'));
        self::assertSame(2, $this->nextRow($day, '17:59'));
        self::assertNull($this->nextRow($day, '18:00'));
    }

    /**
     * @param array<string, string> $replacements applied to example.xml
     */
    private function day(array $replacements = []): ScheduleDay
    {
        ScheduleServer::queueFixture('example.xml', $replacements);
        $conference = self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);

        return self::getContainer()->get(ScheduleViewBuilder::class)->build($conference, self::createUser(), new ScheduleFilter())->days[0];
    }

    private function nextRow(ScheduleDay $day, string $time): ?int
    {
        return $day->nextRow(new \DateTimeImmutable('2026-08-14 '.$time.' Europe/Berlin'));
    }
}
