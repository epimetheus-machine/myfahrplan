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

    public function testPositionBetweenTalks(): void
    {
        // Opening Ceremony 10:00–10:30, Mapping the Rails 11:00–12:00.
        $day = $this->day();

        self::assertNull($this->positionAt($day, '09:59'));
        self::assertSame([0, 0.0], $this->positionAt($day, '10:00'));
        // The first row lasts until the next talk starts, not only until its own ends.
        self::assertSame([0, 0.25], $this->positionAt($day, '10:15'));
        self::assertSame([0, 0.75], $this->positionAt($day, '10:45'));
        self::assertSame([1, 0.0], $this->positionAt($day, '11:00'));
        self::assertSame([1, 0.5], $this->positionAt($day, '11:30'));
        self::assertNull($this->positionAt($day, '12:00'));
    }

    public function testTalksWithTheSameStartShareTheTime(): void
    {
        // Mapping the Rails starts with the opening, at 10:00, and ends last, at 11:00.
        $day = $this->day(['<date>2026-08-14T11:00:00+02:00</date>' => '<date>2026-08-14T10:00:00+02:00</date>']);

        self::assertSame([0, 0.5], $this->positionAt($day, '10:15'));
        self::assertSame([1, 0.0], $this->positionAt($day, '10:30'));
        self::assertSame([1, 0.5], $this->positionAt($day, '10:45'));
        self::assertNull($this->positionAt($day, '11:00'));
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

    /**
     * @return array{int, float}|null
     */
    private function positionAt(ScheduleDay $day, string $time): ?array
    {
        $position = $day->positionAt(new \DateTimeImmutable('2026-08-14 '.$time.' Europe/Berlin'));

        return null === $position ? null : [$position['row'], $position['offset']];
    }
}
