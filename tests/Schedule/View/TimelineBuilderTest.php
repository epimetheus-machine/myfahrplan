<?php

namespace App\Tests\Schedule\View;

use App\Schedule\ScheduleImporter;
use App\Schedule\View\ScheduleFilter;
use App\Schedule\View\ScheduleViewBuilder;
use App\Schedule\View\TimelineBuilder;
use App\Schedule\View\TimelineDay;
use App\Schedule\View\TimelineItem;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TimelineBuilderTest extends KernelTestCase
{
    use AccountFactoryTrait;

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testRoomsAndSlots(): void
    {
        $days = $this->timeline();

        self::assertCount(2, $days);
        $day = $days[0];
        self::assertSame([
            ['name' => 'Hall A', 'column' => 2, 'span' => 1],
            ['name' => 'Hall B', 'column' => 3, 'span' => 1],
        ], $day->rooms);
        self::assertSame(3, $day->columnCount);
        // 10:00 to 12:00 in the conference's time zone.
        self::assertSame(24, $day->slotCount);
        self::assertSame(['10:00', '11:00'], array_map(static fn (\DateTimeImmutable $hour): string => $hour->format('H:i'), $day->hours));
        self::assertSame([
            ['Opening Ceremony', 0, 6, 2, 1],
            ['Mapping the Rails', 12, 24, 3, 1],
        ], $this->items($day));

        self::assertSame([['Soldering Workshop', 0, 18, 2, 1]], $this->items($days[1]));
        // Every day has the same rooms, also without talks in them that day.
        self::assertSame($day->rooms, $days[1]->rooms);
        self::assertSame(3, $days[1]->columnCount);
    }

    public function testOverlappingTalksGetLanes(): void
    {
        // Mapping the Rails moves into Hall A, overlapping the opening.
        [$day, $nextDay] = $this->timeline([
            '<room>Hall B</room>' => '<room>Hall A</room>',
            '<date>2026-08-14T11:00:00+02:00</date>' => '<date>2026-08-14T10:15:00+02:00</date>',
        ]);

        self::assertSame([['name' => 'Hall A', 'column' => 2, 'span' => 2]], $day->rooms);
        self::assertSame(3, $day->columnCount);
        self::assertSame([
            ['Opening Ceremony', 0, 6, 2, 1],
            ['Mapping the Rails', 3, 15, 3, 1],
        ], $this->items($day));

        // The room is as wide on the next day; a talk alone in it takes both lanes.
        self::assertSame($day->rooms, $nextDay->rooms);
        self::assertSame([['Soldering Workshop', 0, 18, 2, 2]], $this->items($nextDay));
    }

    /**
     * @param array<string, string> $replacements applied to example.xml
     *
     * @return list<TimelineDay>
     */
    private function timeline(array $replacements = []): array
    {
        ScheduleServer::queueFixture('example.xml', $replacements);
        $conference = self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);
        $view = self::getContainer()->get(ScheduleViewBuilder::class)->build($conference, self::createUser(), new ScheduleFilter());

        return (new TimelineBuilder())->build($view, $conference->getDateTimeZone());
    }

    /**
     * @return list<array{string, int, int, int, int}>
     */
    private function items(TimelineDay $day): array
    {
        return array_map(static fn (TimelineItem $item): array => [$item->row->talk->getTitle(), $item->slotStart, $item->slotEnd, $item->column, $item->span], $day->items);
    }
}
