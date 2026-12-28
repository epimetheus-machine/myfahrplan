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

    public function testCurrentRowMovesWhenTalksEnd(): void
    {
        // Opening Ceremony 10:00–10:30, Mapping the Rails 11:00–12:00.
        $day = $this->day();

        self::assertNull($this->currentRow($day, '09:59'));
        self::assertSame(0, $this->currentRow($day, '10:00'));
        self::assertSame(0, $this->currentRow($day, '10:29'));
        self::assertSame(1, $this->currentRow($day, '10:30'));
        self::assertSame(1, $this->currentRow($day, '11:59'));
        self::assertNull($this->currentRow($day, '12:00'));
    }

    public function testTheFirstTalkThatHasNotEnded(): void
    {
        // The opening lasts until 12:30, longer than the talk after it.
        $day = $this->day(['<duration>00:30</duration>' => '<duration>02:30</duration>']);

        self::assertSame(0, $this->currentRow($day, '12:15'));
        self::assertNull($this->currentRow($day, '12:30'));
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

    private function currentRow(ScheduleDay $day, string $time): ?int
    {
        return $day->currentRow(new \DateTimeImmutable('2026-08-14 '.$time.' Europe/Berlin'));
    }
}
