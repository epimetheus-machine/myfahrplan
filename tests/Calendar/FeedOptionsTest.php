<?php

namespace App\Tests\Calendar;

use App\Calendar\FeedOptions;
use App\Entity\MarkLevel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class FeedOptionsTest extends TestCase
{
    public function testDefaults(): void
    {
        $options = FeedOptions::fromQuery(new Request()->query);

        self::assertSame([MarkLevel::Attending, MarkLevel::Maybe], $options->levels);
        self::assertSame([], $options->conferences);
        self::assertNull($options->alarm);
    }

    public function testReadsValues(): void
    {
        $options = FeedOptions::fromQuery(new Request(['level' => 'Watch_Later, attending,watch_later', 'conference' => 'excamp26,40c3, ,excamp26', 'alarm' => '30'])->query);

        self::assertSame([MarkLevel::WatchLater, MarkLevel::Attending], $options->levels);
        self::assertSame(['excamp26', '40c3'], $options->conferences);
        self::assertSame(30, $options->alarm);
    }

    public function testIgnoresInvalidValues(): void
    {
        $options = FeedOptions::fromQuery(new Request(['level' => 'everything', 'conference' => '../admin,Ex Camp', 'alarm' => '1441'])->query);

        self::assertSame(FeedOptions::DEFAULT_LEVELS, $options->levels);
        self::assertSame([], $options->conferences);
        self::assertNull($options->alarm);

        self::assertSame(0, FeedOptions::fromQuery(new Request(['alarm' => '0'])->query)->alarm);
    }
}
