<?php

namespace App\Tests\Schedule\View;

use App\Schedule\View\ScheduleFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ScheduleFilterTest extends TestCase
{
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
        self::assertTrue($filter->isActive());
    }

    public function testIgnoresInvalidValues(): void
    {
        $filter = ScheduleFilter::fromQuery(new Request(['day' => 'monday', 'room' => '1', 'mark' => 'love', 'track' => '   ', 'q' => ''])->query);

        self::assertSame([], $filter->toQuery());
        self::assertFalse($filter->isActive());
        self::assertSame(ScheduleFilter::TAB_ALL, $filter->tab());
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $tabQuery
     */
    #[DataProvider('provideTabs')]
    public function testTabs(array $query, string $tab, array $tabQuery, bool $active): void
    {
        $filter = ScheduleFilter::fromQuery(new Request($query)->query);

        self::assertSame($tab, $filter->tab());
        self::assertSame($tabQuery, $filter->toTabQuery());
        self::assertSame($active, $filter->isActive());
    }

    /**
     * @return iterable<string, array{array<string, string>, string, array<string, string>, bool}>
     */
    public static function provideTabs(): iterable
    {
        yield 'all' => [[], 'all', [], false];
        yield 'all, from old links' => [['day' => 'all'], 'all', [], false];
        yield 'all, searched' => [['q' => 'rails'], 'all', [], true];
        yield 'a mark without a tab' => [['mark' => 'maybe'], 'all', [], true];
        yield 'day' => [['day' => '2026-08-14'], '2026-08-14', ['day' => '2026-08-14'], false];
        yield 'marked on a day' => [['day' => '2026-08-14', 'mark' => 'marked'], '2026-08-14', ['day' => '2026-08-14'], true];
        yield 'now, more hours' => [['day' => 'now', 'hours' => '5'], 'now', ['day' => 'now'], false];
        yield 'marked' => [['mark' => 'marked'], 'marked', ['mark' => 'marked'], false];
        yield 'new, searched' => [['mark' => 'new', 'q' => 'rails'], 'new', ['mark' => 'new'], true];
        yield 'group' => [['group' => 'all'], 'groups', ['group' => 'all'], false];
        yield 'group, from old links' => [['mark' => 'groups'], 'groups', ['group' => 'all'], false];
        yield 'a group member' => [['group' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01'], 'groups', ['group' => 'all'], true];
        yield 'group on a day' => [['day' => '2026-08-14', 'group' => 'all'], '2026-08-14', ['day' => '2026-08-14'], true];
        yield 'marked, and by the group' => [['mark' => 'marked', 'group' => 'all'], 'marked', ['mark' => 'marked'], true];
        yield 'no room' => [['room' => 'none'], 'no_room', ['room' => 'none'], false];
        yield 'marked without a room' => [['mark' => 'marked', 'room' => 'none'], 'marked', ['mark' => 'marked'], true];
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
        yield 'filters are kept' => [['day' => '2026-08-14', 'q' => 'rails', 'mark' => 'maybe'], '2026-08-15', ['day' => '2026-08-15', 'mark' => 'maybe', 'q' => 'rails']];
        yield 'the hours are not' => [['day' => 'now', 'hours' => '5', 'q' => 'rails'], '2026-08-15', ['day' => '2026-08-15', 'q' => 'rails']];
        yield 'nor is the mark of a tab' => [['mark' => 'new', 'q' => 'rails'], '2026-08-15', ['day' => '2026-08-15', 'q' => 'rails']];
        yield 'nor the room of a tab' => [['room' => 'none', 'q' => 'rails'], 'marked', ['mark' => 'marked', 'q' => 'rails']];
        yield 'marked on a day, to another day' => [['day' => '2026-08-14', 'mark' => 'marked'], '2026-08-15', ['day' => '2026-08-15', 'mark' => 'marked']];
        yield 'marked on a day, to all' => [['day' => '2026-08-14', 'mark' => 'marked', 'q' => 'rails'], 'all', ['q' => 'rails']];
        yield 'marked on a day, to no room' => [['day' => '2026-08-14', 'mark' => 'marked'], 'no_room', ['room' => 'none']];
        yield 'no room on a day, to all' => [['day' => '2026-08-14', 'room' => 'none'], 'all', []];
        yield 'a group member, to a day' => [['group' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01'], 'upcoming', ['day' => 'upcoming', 'group' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01']];
        yield 'a group member, to the group' => [['day' => '2026-08-14', 'group' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01'], 'groups', ['group' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01']];
        yield 'a group member, to all' => [['day' => '2026-08-14', 'group' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01'], 'all', []];
        yield 'a group member, to marked' => [['group' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01'], 'marked', ['mark' => 'marked']];
        yield 'the group, to a day' => [['group' => 'all'], '2026-08-14', ['day' => '2026-08-14']];
        yield 'marked on a day, to the group' => [['day' => '2026-08-14', 'mark' => 'marked'], 'groups', ['group' => 'all']];
        yield 'another mark is replaced' => [['mark' => 'maybe'], 'marked', ['mark' => 'marked']];
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $expected
     */
    #[DataProvider('provideTimeAndWhoseChanges')]
    public function testChangingTimeOrWhose(array $query, ?string $time, ?string $whose, array $expected): void
    {
        $filter = ScheduleFilter::fromQuery(new Request($query)->query);
        $changed = null !== $time ? $filter->toQueryForTime($time) : $filter->toQueryForWhose($whose ?? '');
        self::assertEquals($expected, $changed);

        // One changes, the other stays.
        $result = ScheduleFilter::fromQuery(new Request($changed)->query);
        self::assertSame($time ?? $filter->time(), $result->time());
        self::assertSame($whose ?? $filter->whose(), $result->whose());
    }

    /**
     * @return iterable<string, array{array<string, string>, ?string, ?string, array<string, string>}>
     */
    public static function provideTimeAndWhoseChanges(): iterable
    {
        yield 'marked, to a day' => [['mark' => 'marked', 'q' => 'rails'], '2026-08-14', null, ['day' => '2026-08-14', 'mark' => 'marked', 'q' => 'rails']];
        yield 'marked on a day, to all days' => [['day' => '2026-08-14', 'mark' => 'marked'], 'all', null, ['mark' => 'marked']];
        yield 'a group member, to all days' => [['day' => 'now', 'group' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01'], 'all', null, ['group' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01']];
        yield 'the group, to new' => [['group' => 'all'], 'new', null, ['mark' => 'new', 'group' => 'all']];
        yield 'new, to a day' => [['mark' => 'new'], '2026-08-14', null, ['day' => '2026-08-14']];
        yield 'marked, to no room' => [['mark' => 'marked'], 'no_room', null, ['room' => 'none', 'mark' => 'marked']];
        yield 'no room, to a day' => [['room' => 'none'], '2026-08-14', null, ['day' => '2026-08-14']];
        yield 'upcoming, to marked' => [['day' => 'upcoming', 'track' => 'Science'], null, 'marked', ['day' => 'upcoming', 'track' => 'Science', 'mark' => 'marked']];
        yield 'maybe, to the group' => [['day' => 'upcoming', 'mark' => 'maybe'], null, 'groups', ['day' => 'upcoming', 'group' => 'all']];
        yield 'a group member, to marked' => [['group' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01'], null, 'marked', ['mark' => 'marked']];
        yield 'the group, to all' => [['day' => 'now', 'hours' => '3', 'group' => 'all'], null, 'all', ['day' => 'now', 'hours' => '3']];
        yield 'new, to the group' => [['mark' => 'new'], null, 'groups', ['mark' => 'new', 'group' => 'all']];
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
