<?php

namespace App\Tests\Schedule\View;

use App\Schedule\View\ScheduleFilter;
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
        ])->query);

        self::assertSame(['day' => '2026-08-14', 'room' => '8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01', 'track' => 'Science', 'mark' => 'watch_later', 'tag' => 'must see', 'q' => 'rails'], $filter->toQuery());
        self::assertTrue($filter->isActive());
    }

    public function testIgnoresInvalidValues(): void
    {
        $filter = ScheduleFilter::fromQuery(new Request(['day' => 'monday', 'room' => '1', 'mark' => 'love', 'track' => '   ', 'q' => ''])->query);

        self::assertSame([], $filter->toQuery());
        self::assertFalse($filter->isActive());
        self::assertSame('2026-08-15', $filter->withDefaultDay('2026-08-15')->day);
    }

    public function testChosenDayOverridesTheDefault(): void
    {
        foreach (['2026-08-14' => '2026-08-14', 'all' => null] as $day => $expected) {
            $filter = ScheduleFilter::fromQuery(new Request(['day' => $day, 'q' => 'rails'])->query)->withDefaultDay('2026-08-15');

            self::assertSame($expected, $filter->day);
            self::assertSame(['day' => $day, 'q' => 'rails'], $filter->toQuery());
            // The day has its own tabs; it isn't one of the filters to reset.
            self::assertTrue($filter->isActive());
        }

        $filter = ScheduleFilter::fromQuery(new Request(['day' => '2026-08-14'])->query);
        self::assertFalse($filter->isActive());
    }
}
