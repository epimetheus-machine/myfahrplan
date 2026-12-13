<?php

namespace App\Tests\Schedule\View;

use App\Schedule\ScheduleImporter;
use App\Schedule\View\Fahrplan\Fahrplan;
use App\Schedule\View\Fahrplan\FahrplanBuilder;
use App\Schedule\View\Fahrplan\FahrplanRow;
use App\Schedule\View\Fahrplan\FahrplanSection;
use App\Schedule\View\ScheduleFilter;
use App\Schedule\View\ScheduleViewBuilder;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FahrplanBuilderTest extends KernelTestCase
{
    use AccountFactoryTrait;

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function tracks(): iterable
    {
        yield 'initials' => ['Ethics, Society and Politics', 'ESP'];
        yield 'two words' => ['Security and Hacking', 'SCH'];
        yield 'one word' => ['Science', 'SCN'];
        yield 'first letter kept' => ['Entertainment', 'ENT'];
        yield 'short word' => ['LLVM', 'LLVM'];
        yield 'filler words' => ['Art, Culture and Beauty', 'ACB'];
        yield 'at most four initials' => ['Audio, Video & Graphics Creation', 'AVGC'];
        yield 'umlauts' => ['Bits & Bäume', 'BTB'];
        yield 'no letters' => ['&', 'NAT'];
    }

    #[DataProvider('tracks')]
    public function testTrackCode(string $track, string $code): void
    {
        self::assertSame($code, FahrplanBuilder::trackCode($track));
    }

    public function testTrackCodesAreUnique(): void
    {
        self::assertSame(
            ['Science' => 'SCN', 'Scenic' => 'SCN2', 'Nat' => 'NAT2'],
            FahrplanBuilder::trackCodes(['Science', 'Scenic', 'Nat']),
        );
    }

    public function testAllDays(): void
    {
        $fahrplan = $this->fahrplan(new ScheduleFilter());

        self::assertSame(['Hall A', 'Hall B'], array_map(static fn ($room): string => $room->getName(), $fahrplan->platforms));
        self::assertSame(['Tag 1', 'Tag 2'], array_map(static fn (FahrplanSection $section): string => $section->label, $fahrplan->sections));
        self::assertSame([
            ['Opening Ceremony', 'CMM', '101', 1],
            ['Mapping the Rails', 'SCN', '102', 2],
        ], $this->rows($fahrplan->sections[0]));
    }

    public function testSingleDayIsDividedIntoHours(): void
    {
        $fahrplan = $this->fahrplan(new ScheduleFilter(day: '2026-08-14', dayChosen: true));

        self::assertSame(['09.00 — 12.00'], array_map(static fn (FahrplanSection $section): string => $section->label, $fahrplan->sections));
    }

    public function testShortTalksAreCommuterTrains(): void
    {
        $fahrplan = $this->fahrplan(new ScheduleFilter(), ['<duration>00:30</duration>' => '<duration>00:10</duration>']);

        self::assertSame([true, false], array_map(static fn (FahrplanRow $row): bool => $row->short, $fahrplan->sections[0]->rows));
    }

    public function testLongTalksAreNightTrains(): void
    {
        $fahrplan = $this->fahrplan(new ScheduleFilter(), ['<duration>01:00</duration>' => '<duration>01:29</duration>']);

        self::assertSame(
            [[false, false], [true]],
            array_map(static fn (FahrplanSection $section): array => array_map(static fn (FahrplanRow $row): bool => $row->nightTrain, $section->rows), $fahrplan->sections),
        );
    }

    public function testTitlesOfOnlyLetters(): void
    {
        $fahrplan = $this->fahrplan(new ScheduleFilter(), ['Mapping the Rails' => 'Mapping the Rails, again']);

        self::assertSame(
            [[true, false], [true]],
            array_map(static fn (FahrplanSection $section): array => array_map(static fn (FahrplanRow $row): bool => $row->lettersOnly, $section->rows), $fahrplan->sections),
        );
    }

    public function testTrainNumberWithoutNumericId(): void
    {
        $fahrplan = $this->fahrplan(new ScheduleFilter(), ['id="101"' => 'id="opening"']);

        $number = $fahrplan->sections[0]->rows[0]->trainNumber;
        self::assertMatchesRegularExpression('/^\d{5}$/', $number);
        // The same on every import.
        self::assertSame($number, $this->fahrplan(new ScheduleFilter(), ['id="101"' => 'id="opening"'])->sections[0]->rows[0]->trainNumber);
    }

    /**
     * @param array<string, string> $replacements applied to example.xml
     */
    private function fahrplan(ScheduleFilter $filter, array $replacements = []): Fahrplan
    {
        ScheduleServer::queueFixture('example.xml', $replacements);
        $conference = self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL.'?'.uniqid(), 60);
        $view = self::getContainer()->get(ScheduleViewBuilder::class)->build($conference, self::createUser(uniqid().'@example.org'), $filter);

        return (new FahrplanBuilder())->build($view, $conference->getDateTimeZone());
    }

    /**
     * @return list<array{string, string, string, ?int}>
     */
    private function rows(FahrplanSection $section): array
    {
        return array_map(static fn (FahrplanRow $row): array => [$row->talk->getTitle(), $row->trackCode, $row->trainNumber, $row->platform], $section->rows);
    }
}
