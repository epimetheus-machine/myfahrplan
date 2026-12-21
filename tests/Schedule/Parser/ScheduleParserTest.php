<?php

namespace App\Tests\Schedule\Parser;

use App\Schedule\InvalidScheduleException;
use App\Schedule\Model\ParsedPerson;
use App\Schedule\Model\ParsedSchedule;
use App\Schedule\Model\ParsedTalk;
use App\Schedule\Parser\IcsScheduleParser;
use App\Schedule\Parser\JsonScheduleParser;
use App\Schedule\Parser\ScheduleParser;
use App\Schedule\Parser\XmlScheduleParser;
use App\Schedule\ScheduleFormat;
use App\Tests\Schedule\ScheduleServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ScheduleParserTest extends TestCase
{
    private ScheduleParser $parser;

    protected function setUp(): void
    {
        $this->parser = new ScheduleParser(new XmlScheduleParser(), new JsonScheduleParser(), new IcsScheduleParser());
    }

    /**
     * @return iterable<string, array{string, ScheduleFormat}>
     */
    public static function fixtures(): iterable
    {
        yield 'xml' => ['example.xml', ScheduleFormat::Xml];
        yield 'json' => ['example.json', ScheduleFormat::Json];
        yield 'json v2' => ['example.v2.json', ScheduleFormat::JsonV2];
    }

    #[DataProvider('fixtures')]
    public function testParsesConference(string $fixture, ScheduleFormat $format): void
    {
        $schedule = $this->parser->parse(ScheduleServer::fixture($fixture));

        self::assertSame($format, $schedule->format);
        self::assertSame('Example Camp 2026', $schedule->title);
        self::assertSame('excamp26', $schedule->acronym);
        self::assertSame('1.0 Alpaca', $schedule->version);
        self::assertSame('Europe/Berlin', $schedule->timeZone);
        self::assertSame('2026-08-14', $schedule->startDate?->format('Y-m-d'));
        self::assertSame('2026-08-15', $schedule->endDate?->format('Y-m-d'));
        self::assertSame(['Hall A', 'Hall B'], array_map(static fn ($room): string => $room->name, $schedule->rooms));
        self::assertSame('8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01', $schedule->rooms[0]->guid);
        self::assertSame([], $schedule->warnings);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fixtureFiles(): iterable
    {
        yield 'xml' => ['example.xml'];
        yield 'json' => ['example.json'];
    }

    #[DataProvider('fixtureFiles')]
    public function testParsesTalks(string $fixture): void
    {
        $talks = $this->parser->parse(ScheduleServer::fixture($fixture))->talks;
        self::assertCount(3, $talks);

        [$opening, $rails, $workshop] = $talks;
        self::assertSame('5f3c1e2a-7b8d-4c9e-a0f1-000000000101', $opening->guid->toRfc4122());
        self::assertSame('101', $opening->sourceId);
        self::assertSame('OPEN3X', $opening->code);
        self::assertSame('Opening Ceremony', $opening->title);
        self::assertNull($opening->subtitle);
        self::assertSame('2026-08-14T08:00:00+00:00', $opening->start->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertSame(30, $opening->durationMinutes);
        self::assertSame('Hall A', $opening->room);
        self::assertSame('Community', $opening->track);
        self::assertSame('lecture', $opening->type);
        self::assertSame('en', $opening->language);
        self::assertFalse($opening->doNotRecord);
        self::assertSame('excamp26-101-opening-ceremony', $opening->slug);
        self::assertSame('Welcome to Example Camp.', $opening->abstract);
        self::assertSame('What to expect in the next two days.', $opening->description);
        self::assertSame('https://schedule.example.org/talk/101', $opening->url);
        self::assertEquals([new ParsedPerson('guid:c2f1d6e8-4a3b-4c5d-8e9f-0000000000a1', 'Alice Example', 'c2f1d6e8-4a3b-4c5d-8e9f-0000000000a1', '1')], $opening->persons);

        self::assertSame('Open data for railway nerds', $rails->subtitle);
        self::assertNull($rails->description);
        self::assertSame(['id:2', 'id:3'], array_map(static fn (ParsedPerson $person): string => $person->key, $rails->persons));

        // Only some schedules say whether a talk is recorded.
        self::assertNull($rails->doNotRecord);
        self::assertTrue($workshop->doNotRecord);

        self::assertSame(90, $workshop->durationMinutes);
        self::assertSame('Carol Example', $workshop->persons[0]->name);
        self::assertSame('id:3', $workshop->persons[0]->key);
    }

    public function testXmlAndJsonGiveTheSameResult(): void
    {
        $xml = $this->parser->parse(ScheduleServer::fixture('example.xml'));
        $json = $this->parser->parse(ScheduleServer::fixture('example.json'));

        self::assertEquals(self::normalize($xml), self::normalize($json));
    }

    public function testParsesJsonV2Talks(): void
    {
        $talks = $this->parser->parse(ScheduleServer::fixture('example.v2.json'))->talks;

        // Without the break, which is no talk, and the withdrawn talk.
        self::assertSame(['Opening Ceremony', 'Mapping the Rails', 'Late Night Lockpicking', 'Tea Meetup', 'Soldering Workshop'], array_map(static fn (ParsedTalk $talk): string => $talk->title, $talks));
        [$opening, $rails, $lockpicking, $tea, $workshop] = $talks;

        self::assertSame('5f3c1e2a-7b8d-4c9e-a0f1-000000000101', $opening->guid->toRfc4122());
        // Without an id, the code identifies the talk in the schedule.
        self::assertSame('OPEN3X', $opening->sourceId);
        self::assertSame('OPEN3X', $opening->code);
        self::assertNull($opening->subtitle);
        self::assertSame('2026-08-14T08:00:00+00:00', $opening->start->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertSame(30, $opening->durationMinutes);
        self::assertSame('2026-08-14', $opening->day?->format('Y-m-d'));
        self::assertSame('Hall A', $opening->room);
        self::assertNull($opening->location);
        // Tracks are referenced by slug.
        self::assertSame('Community', $opening->track);
        self::assertSame('Talk', $opening->type);
        self::assertSame('en', $opening->language);
        // The room records by default.
        self::assertFalse($opening->doNotRecord);
        self::assertSame('excamp26-101-opening-ceremony', $opening->slug);
        self::assertSame('Welcome to Example Camp.', $opening->abstract);
        // Texts by language: the talk's language.
        self::assertSame('What to expect in the next two days.', $opening->description);
        self::assertSame('https://schedule.example.org/talk/101', $opening->url);
        self::assertEquals([new ParsedPerson('guid:c2f1d6e8-4a3b-4c5d-8e9f-0000000000a1', 'Alice Example', 'c2f1d6e8-4a3b-4c5d-8e9f-0000000000a1', null)], $opening->persons);

        // Rooms are referenced by guid; the first of several languages.
        self::assertSame('Hall B', $rails->room);
        self::assertSame('de', $rails->language);
        self::assertNull($rails->doNotRecord);
        self::assertSame(['Bob Builder', 'Carol Example'], array_map(static fn (ParsedPerson $person): string => $person->name, $rails->persons));

        // Not placed in a room: after midnight, still on the first day.
        self::assertNull($lockpicking->room);
        self::assertSame('Lockpicking Village', $lockpicking->location);
        self::assertSame('2026-08-14', $lockpicking->day?->format('Y-m-d'));
        self::assertSame(45, $lockpicking->durationMinutes);
        self::assertNull($lockpicking->abstract);
        self::assertNull($lockpicking->language);
        self::assertSame('Workshop', $lockpicking->type);

        // The location as the schedule gives it.
        self::assertNull($tea->room);
        self::assertSame('TBA', $tea->location);

        self::assertSame(90, $workshop->durationMinutes);
        self::assertSame('2026-08-15', $workshop->day?->format('Y-m-d'));
        self::assertSame('Hardware', $workshop->track);
    }

    public function testJsonV2AndJsonGiveTheSameTalksInRooms(): void
    {
        $json = $this->parser->parse(ScheduleServer::fixture('example.json'))->talks;
        $v2 = array_values(array_filter($this->parser->parse(ScheduleServer::fixture('example.v2.json'))->talks, static fn (ParsedTalk $talk): bool => null !== $talk->room));

        $essentials = static fn (ParsedTalk $talk): array => [$talk->guid->toRfc4122(), $talk->title, $talk->start->getTimestamp(), $talk->durationMinutes, $talk->room, $talk->track, $talk->day?->format('Y-m-d'), $talk->url, $talk->slug];
        self::assertSame(array_map($essentials, $json), array_map($essentials, $v2));
    }

    public function testIgnoresByteOrderMarkAndWhiteSpace(): void
    {
        $schedule = $this->parser->parse("\u{FEFF}\n  ".ScheduleServer::fixture('example.json'));

        self::assertSame(ScheduleFormat::Json, $schedule->format);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidSchedules(): iterable
    {
        yield 'neither format' => ['Hello world', 'neither a schedule.xml, a schedule.json nor an iCalendar file'];
        yield 'broken xml' => ['<schedule><conference>', 'The XML file could not be read'];
        yield 'other xml' => ['<html><body/></html>', 'its root element is <html>'];
        yield 'xml without title' => ['<schedule><version>1</version><conference><acronym>x</acronym></conference></schedule>', 'no conference title'];
        yield 'broken json' => ['{"schedule": ', 'The JSON file could not be read'];
        yield 'other json' => ['{"talks": []}', 'it has no "schedule.conference" object'];
        yield 'json without title' => ['{"schedule": {"conference": {"acronym": "x"}}}', 'no conference title'];
        yield 'json v2 without title' => ['{"schedule": {"conference": {"acronym": "x"}, "events": []}}', 'no conference title'];
    }

    #[DataProvider('invalidSchedules')]
    public function testRejectsInvalidSchedules(string $content, string $message): void
    {
        $this->expectException(InvalidScheduleException::class);
        $this->expectExceptionMessage($message);

        $this->parser->parse($content);
    }

    public function testDerivesStableGuidForTalksWithoutGuid(): void
    {
        $content = str_replace('guid="5f3c1e2a-7b8d-4c9e-a0f1-000000000101" ', '', ScheduleServer::fixture('example.xml'));

        $first = $this->parser->parse($content)->talks[0];
        $second = $this->parser->parse($content)->talks[0];

        self::assertTrue($first->guid->equals($second->guid));
        self::assertNotSame('5f3c1e2a-7b8d-4c9e-a0f1-000000000101', $first->guid->toRfc4122());
        self::assertFalse($first->guid->equals($this->parser->parse($content)->talks[1]->guid));
    }

    public function testSkipsTalksWithoutStartTime(): void
    {
        $content = strtr(ScheduleServer::fixture('example.xml'), [
            '<date>2026-08-14T10:00:00+02:00</date>' => '',
            '<start>10:00</start>' => '<start>soon</start>',
        ]);

        $schedule = $this->parser->parse($content);

        self::assertCount(2, $schedule->talks);
        self::assertSame(['Skipped the talk "Opening Ceremony": it has no valid start time.'], $schedule->warnings);
    }

    public function testTakesPretalxCodeFromTheUrl(): void
    {
        // pretalx's XML export has no code attribute, but the talk URL has it.
        $content = str_replace(' code="OPEN3X"', '', ScheduleServer::fixture('example.xml'));
        $content = str_replace('https://schedule.example.org/talk/101', 'https://cfp.example.org/excamp26/talk/3XCCN3/', $content);
        $content = str_replace(' code="RAIL7Q"', '', $content);

        [$opening, $rails] = $this->parser->parse($content)->talks;

        self::assertSame('3XCCN3', $opening->code);
        // Numeric ids in URLs of other tools are no codes.
        self::assertNull($rails->code);
    }

    public function testUsesDayAndStartTimeWithoutDate(): void
    {
        $content = str_replace('<date>2026-08-15T14:00:00+02:00</date>', '', ScheduleServer::fixture('example.xml'));

        $workshop = $this->parser->parse($content)->talks[2];

        // 14:00 in the conference's time zone (CEST).
        self::assertSame('2026-08-15T12:00:00+00:00', $workshop->start->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
    }

    public function testUsesEndWithoutDuration(): void
    {
        $content = str_replace('"duration": "01:30",', '"end": "2026-08-15T15:45:00+02:00",', ScheduleServer::fixture('example.json'));

        self::assertSame(105, $this->parser->parse($content)->talks[2]->durationMinutes);
    }

    public function testDoesNotExpandEntities(): void
    {
        $content = strtr(ScheduleServer::fixture('example.xml'), [
            '<?xml version="1.0" encoding="utf-8"?>' => '<?xml version="1.0" encoding="utf-8"?><!DOCTYPE schedule [<!ENTITY secret SYSTEM "file:///etc/hostname">]>',
            '<title>Opening Ceremony</title>' => '<title>Opening &secret;</title>',
        ]);

        // The entity is dropped, not replaced with the file's content.
        self::assertSame('Opening', $this->parser->parse($content)->talks[0]->title);
    }

    public function testParsesPentabarf(): void
    {
        $schedule = $this->parser->parse(ScheduleServer::fixture('pentabarf.xml'));

        self::assertSame([], $schedule->warnings);
        self::assertSame('ExampleCon 2026', $schedule->title);
        self::assertSame('Europe/Brussels', $schedule->timeZone);
        self::assertCount(1, $schedule->talks);

        $talk = $schedule->talks[0];
        self::assertSame('Welcome to ExampleCon', $talk->title);
        self::assertSame('Main Hall', $talk->room);
        self::assertSame(['Example Staff'], array_map(static fn (ParsedPerson $person): string => $person->name, $talk->persons));
        // Pentabarf gives abstracts as HTML; the app stores them as Markdown.
        self::assertSame("Welcome and **opening** talk.\n\n- See the [website](https://example.org/)\n- Run `make`", $talk->abstract);
        self::assertNull($talk->description);
    }

    public function testParsesIndicoIcs(): void
    {
        $schedule = $this->parser->parse(ScheduleServer::fixture('indico.ics'));

        self::assertSame(ScheduleFormat::Ics, $schedule->format);
        self::assertSame([], $schedule->warnings);
        self::assertNull($schedule->title);
        self::assertNull($schedule->timeZone);
        self::assertSame('2026-03-03', $schedule->startDate?->format('Y-m-d'));
        self::assertSame('2026-03-04', $schedule->endDate?->format('Y-m-d'));
        self::assertSame(['Example University', 'Lecture Hall 1'], array_map(static fn ($room): string => $room->name, $schedule->rooms));
        self::assertCount(2, $schedule->talks);

        [$talk, $tour] = $schedule->talks;
        self::assertSame('Research Software in Practice: Lessons from Ten Years of Maintaining Scientific Code', $talk->title);
        self::assertSame('2026-03-03T09:00:00+00:00', $talk->start->format(\DATE_ATOM));
        self::assertSame(30, $talk->durationMinutes);
        // Indico appends the venue to the room.
        self::assertSame('Lecture Hall 1', $talk->room);
        self::assertSame('https://events.example.org/event/12/contributions/101/', $talk->url);
        self::assertSame('indico-contribution-101@events.example.org', $talk->sourceId);
        // Speakers come from the description's first line, without affiliations.
        self::assertSame(['Ada Lovelace', 'Grace Hopper'], array_map(static fn (ParsedPerson $person): string => $person->name, $talk->persons));
        self::assertSame("First paragraph, with a comma.\n\nSecond paragraph.", $talk->abstract);

        self::assertSame([], $tour->persons);
        self::assertNull($tour->abstract);
        self::assertSame(90, $tour->durationMinutes);

        // The guid is derived from the UID, so it stays the same between imports.
        self::assertTrue($talk->guid->equals($this->parser->parse(ScheduleServer::fixture('indico.ics'))->talks[0]->guid));
    }

    public function testParsesIcs(): void
    {
        $schedule = $this->parser->parse(<<<'ICS'
            BEGIN:VCALENDAR
            VERSION:2.0
            PRODID:-//Example//Planner//EN
            X-WR-CALNAME:Example Conference
            X-WR-TIMEZONE:Europe/Berlin
            BEGIN:VEVENT
            UID:5f3c1e2a-7b8d-4c9e-a0f1-000000000201
            SUMMARY:Keynote
            DTSTART;TZID=Europe/Berlin:20260601T100000
            DURATION:PT45M
            LOCATION:Hall (Main)
            CATEGORIES:Opening,Plenary
            DESCRIPTION:Hello.
            END:VEVENT
            BEGIN:VEVENT
            UID:all-day@example.org
            SUMMARY:Excursion
            DTSTART;VALUE=DATE:20260602
            END:VEVENT
            BEGIN:VEVENT
            UID:no-start@example.org
            SUMMARY:Sometime
            END:VEVENT
            END:VCALENDAR
            ICS);

        self::assertSame('Example Conference', $schedule->title);
        self::assertSame('Europe/Berlin', $schedule->timeZone);
        self::assertSame([
            'Skipped the talk "Excursion": it lasts all day.',
            'Skipped the talk "Sometime": it has no valid start time.',
        ], $schedule->warnings);
        self::assertCount(1, $schedule->talks);

        $keynote = $schedule->talks[0];
        self::assertSame('5f3c1e2a-7b8d-4c9e-a0f1-000000000201', $keynote->guid->toRfc4122());
        self::assertSame('2026-06-01T08:00:00+00:00', $keynote->start->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertSame(45, $keynote->durationMinutes);
        // Only Indico's locations end with the venue.
        self::assertSame('Hall (Main)', $keynote->room);
        self::assertSame('Opening', $keynote->track);
        self::assertSame('Hello.', $keynote->abstract);
    }

    /**
     * @return array<string, mixed>
     */
    private static function normalize(ParsedSchedule $schedule): array
    {
        return [
            'conference' => [$schedule->title, $schedule->acronym, $schedule->version, $schedule->timeZone, $schedule->startDate, $schedule->endDate],
            'rooms' => $schedule->rooms,
            'talks' => array_map(static fn (ParsedTalk $talk): array => [
                'guid' => $talk->guid->toRfc4122(),
                'start' => $talk->start->getTimestamp(),
            ] + array_diff_key(get_object_vars($talk), ['guid' => 0, 'start' => 0]), $schedule->talks),
        ];
    }
}
