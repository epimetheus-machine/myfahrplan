<?php

namespace App\Tests\Schedule\View;

use App\Schedule\View\ScheduleFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ScheduleFilterTest extends TestCase
{
    private const string MEMBER = '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01';

    public function testReadsValidValues(): void
    {
        $filter = ScheduleFilter::fromQuery(new Request([
            'day' => '2026-08-14',
            'room' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01',
            'track' => ' Science ',
            'mark' => 'watch_later',
            'tag' => 'must see',
            'q' => 'rails',
            'group' => 'someone',
        ])->query);

        self::assertSame(['day' => '2026-08-14', 'room' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01', 'track' => 'Science', 'mark' => 'watch_later', 'tag' => 'must see', 'q' => 'rails'], $filter->toQuery());
        self::assertSame($filter->toQuery(), $filter->active());
    }

    public function testIgnoresInvalidValues(): void
    {
        $filter = ScheduleFilter::fromQuery(new Request(['day' => 'monday', 'room' => '1', 'mark' => 'love', 'track' => '   ', 'q' => ''])->query);

        self::assertSame([], $filter->toQuery());
        self::assertSame([], $filter->active());
        self::assertSame(ScheduleFilter::TAB_SCHEDULE, $filter->tab());
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('provideTabs')]
    public function testTabs(array $query, string $tab, bool $plain = false): void
    {
        $filter = ScheduleFilter::fromQuery(new Request($query)->query);

        self::assertSame($tab, $filter->tab());
        self::assertSame($plain, $filter->isPlainSchedule());
        // Only the schedule can be filtered further.
        self::assertSame('schedule' === $tab ? $filter->toQuery() : [], $filter->active());
    }

    /**
     * @return iterable<string, array{0: array<string, string>, 1: string, 2?: bool}>
     */
    public static function provideTabs(): iterable
    {
        yield 'schedule' => [[], 'schedule', true];
        yield 'schedule, from old links' => [['day' => 'all'], 'schedule', true];
        yield 'upcoming, from old links' => [['day' => 'upcoming'], 'schedule', true];
        yield 'marked' => [['mark' => 'marked'], 'schedule', true];
        yield 'group' => [['group' => 'all'], 'schedule', true];
        yield 'group, from old links' => [['mark' => 'groups'], 'schedule', true];
        yield 'a group member' => [['group' => self::MEMBER], 'schedule', true];
        yield 'searched' => [['q' => 'rails'], 'schedule'];
        yield 'another mark' => [['mark' => 'maybe'], 'schedule'];
        yield 'marked, and by the group' => [['mark' => 'marked', 'group' => 'all'], 'schedule'];
        yield 'day' => [['day' => '2026-08-14'], 'schedule'];
        yield 'now' => [['day' => 'now', 'hours' => '5'], 'now'];
        yield 'new' => [['mark' => 'new'], 'new'];
        yield 'new, searched' => [['mark' => 'new', 'q' => 'rails'], 'schedule'];
        yield 'no room' => [['room' => 'none'], 'no_room'];
        yield 'marked without a room' => [['mark' => 'marked', 'room' => 'none'], 'schedule'];
    }

    public function testNowHasNoFilterButWhoseTalks(): void
    {
        $query = static fn (array $query): array => ScheduleFilter::fromQuery(new Request(['day' => 'now', 'hours' => '3', 'q' => 'rails', 'track' => 'Science', ...$query])->query)->toQuery();

        self::assertEquals(['day' => 'now', 'hours' => '3'], $query(['mark' => 'unmarked']));
        self::assertEquals(['day' => 'now', 'hours' => '3', 'mark' => 'marked'], $query(['mark' => 'maybe']));
        self::assertEquals(['day' => 'now', 'hours' => '3', 'group' => self::MEMBER], $query(['group' => self::MEMBER]));
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $expected
     */
    #[DataProvider('provideTabChanges')]
    public function testChangingTabs(array $query, string $tab, array $expected): void
    {
        $filter = ScheduleFilter::fromQuery(new Request($query)->query);

        self::assertSame($expected, $filter->toQueryForTab($tab));
        // The link leads to the tab it is on.
        self::assertSame($tab, ScheduleFilter::fromQuery(new Request($expected)->query)->tab());
    }

    /**
     * @return iterable<string, array{array<string, string>, string, array<string, string>}>
     */
    public static function provideTabChanges(): iterable
    {
        yield 'filters are not kept' => [['day' => '2026-08-14', 'q' => 'rails'], 'now', ['day' => 'now']];
        yield 'nor by the schedule itself' => [['day' => '2026-08-14', 'q' => 'rails'], 'schedule', []];
        yield 'whose talks is' => [['mark' => 'marked', 'q' => 'rails'], 'now', ['day' => 'now', 'mark' => 'marked']];
        yield 'also back' => [['day' => 'now', 'hours' => '5', 'group' => self::MEMBER], 'schedule', ['group' => self::MEMBER]];
        yield 'not for the new talks' => [['mark' => 'marked'], 'new', ['mark' => 'new']];
        yield 'nor those without a room' => [['group' => 'all'], 'no_room', ['room' => 'none']];
        yield 'new, to the schedule' => [['mark' => 'new'], 'schedule', []];
        yield 'no room, to now' => [['room' => 'none'], 'now', ['day' => 'now']];
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $expected
     */
    #[DataProvider('provideWhoseChanges')]
    public function testChangingWhose(array $query, string $whose, array $expected): void
    {
        $changed = ScheduleFilter::fromQuery(new Request($query)->query)->toQueryForWhose($whose);

        self::assertEquals($expected, $changed);
        self::assertSame($whose, ScheduleFilter::fromQuery(new Request($changed)->query)->whose());
    }

    /**
     * @return iterable<string, array{array<string, string>, string, array<string, string>}>
     */
    public static function provideWhoseChanges(): iterable
    {
        yield 'filters are kept' => [['day' => '2026-08-14', 'track' => 'Science'], 'marked', ['day' => '2026-08-14', 'track' => 'Science', 'mark' => 'marked']];
        yield 'maybe, to the group' => [['mark' => 'maybe'], 'groups', ['group' => 'all']];
        yield 'a group member, to marked' => [['group' => self::MEMBER], 'marked', ['mark' => 'marked']];
        yield 'the group, to all' => [['day' => 'now', 'hours' => '3', 'group' => 'all'], 'all', ['day' => 'now', 'hours' => '3']];
    }

    public function testMainStagesDoNotApplyToARoomOrTheUsersTalks(): void
    {
        self::assertTrue(ScheduleFilter::fromQuery(new Request()->query)->isMainStagesApplicable());
        self::assertTrue(ScheduleFilter::fromQuery(new Request(['mark' => 'unmarked'])->query)->isMainStagesApplicable());
        foreach (['room' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01', 'mark' => 'marked'] as $name => $value) {
            self::assertFalse(ScheduleFilter::fromQuery(new Request([$name => $value])->query)->isMainStagesApplicable(), $name);
        }
    }
}
