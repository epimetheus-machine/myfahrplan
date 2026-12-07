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
    }
}
