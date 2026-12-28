<?php

namespace App\Tests\Schedule;

use App\Entity\Conference;
use App\Entity\ConferencePerson;
use App\Entity\ImportStatus;
use App\Entity\ImportTrigger;
use App\Entity\Room;
use App\Entity\Talk;
use App\Entity\TalkChange;
use App\Entity\TalkChangeType;
use App\Entity\TalkState;
use App\Schedule\InvalidScheduleException;
use App\Schedule\ScheduleFetchException;
use App\Schedule\ScheduleImporter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ScheduleImporterTest extends KernelTestCase
{
    /** Changes to example.xml: one talk moved, one replaced, a speaker renamed. */
    private const array CHANGES = [
        '<date>2026-08-14T10:00:00+02:00</date>' => '<date>2026-08-14T10:30:00+02:00</date>',
        'Welcome to Example Camp.' => 'Welcome to Example Camp 2026.',
        '5f3c1e2a-7b8d-4c9e-a0f1-000000000102' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202',
        'Carol Example' => 'Carol E.',
    ];

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testCreateConference(): void
    {
        ScheduleServer::queueFixture('example.xml', headers: ['ETag' => '"v1"']);

        $conference = $this->importer()->createConference(ScheduleServer::URL, 60);

        self::assertSame('excamp26', $conference->getSlug());
        self::assertSame('Example Camp 2026', $conference->getTitle());
        self::assertSame('Europe/Berlin', $conference->getTimeZone());
        self::assertSame('2026-08-14', $conference->getStartDate()?->format('Y-m-d'));
        self::assertSame('"v1"', $conference->getEtag());
        self::assertNotNull($conference->getLastSuccessfulImportAt());

        $this->entityManager()->clear();
        self::assertCount(2, $this->entityManager()->getRepository(Room::class)->findAll());
        self::assertCount(3, $this->entityManager()->getRepository(ConferencePerson::class)->findAll());

        $talks = $this->talks();
        self::assertCount(3, $talks);
        $rails = $talks['5f3c1e2a-7b8d-4c9e-a0f1-000000000102'];
        self::assertSame('Mapping the Rails', $rails->getTitle());
        self::assertSame('Hall B', $rails->getRoom()?->getName());
        self::assertSame(['Bob Builder', 'Carol Example'], array_map(static fn (ConferencePerson $p): string => $p->getName(), $rails->getPersons()));
        self::assertSame('2026-08-14T09:00:00+00:00', $rails->getStartsAt()->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertSame(0, $rails->getSequence());
        // Not recorded only where the schedule says so.
        self::assertNull($rails->getDoNotRecord());
        self::assertFalse($rails->isNotRecorded());
        self::assertTrue($talks['5f3c1e2a-7b8d-4c9e-a0f1-000000000103']->isNotRecorded());
        self::assertFalse($talks['5f3c1e2a-7b8d-4c9e-a0f1-000000000101']->getDoNotRecord());

        // The first import is not a change users need to hear about.
        self::assertCount(0, $this->entityManager()->getRepository(TalkChange::class)->findAll());
    }

    public function testCreateConferenceWithOwnTitleAndSlug(): void
    {
        ScheduleServer::queueFixture('example.json');

        $conference = $this->importer()->createConference(ScheduleServer::URL, null, 'Camp', 'camp');

        self::assertSame('camp', $conference->getSlug());
        self::assertSame('Camp', $conference->getTitle());
        self::assertNull($conference->getRefreshInterval());
    }

    public function testTimeZoneIsUsedWhenScheduleNamesNone(): void
    {
        ScheduleServer::queueContent(str_replace('"time_zone_name": "Europe/Berlin",', '', ScheduleServer::fixture('example.json')));

        $conference = $this->importer()->createConference(ScheduleServer::URL, 60, timeZone: 'America/New_York');

        self::assertSame('America/New_York', $conference->getTimeZone());
    }

    public function testTimeZoneFromScheduleTakesPrecedence(): void
    {
        ScheduleServer::queueFixture('example.json');

        $conference = $this->importer()->createConference(ScheduleServer::URL, 60, timeZone: 'America/New_York');

        self::assertSame('Europe/Berlin', $conference->getTimeZone());
    }

    public function testCreateConferenceFromIcs(): void
    {
        ScheduleServer::queueFixture('indico.ics');

        $conference = $this->importer()->createConference('https://events.example.org/event/12/event.ics?scope=contribution', 60, timeZone: 'Europe/Berlin');

        // The file has no title, so the URL is used.
        self::assertSame('events.example.org/event/12/event.ics', $conference->getTitle());
        self::assertSame('events-example-org-event-12-event-ics', $conference->getSlug());
        self::assertSame('Europe/Berlin', $conference->getTimeZone());
        self::assertSame('2026-03-03', $conference->getStartDate()?->format('Y-m-d'));
        self::assertCount(2, $this->entityManager()->getRepository(Talk::class)->findBy(['conference' => $conference]));
    }

    public function testIcsWithNewTimestampIsUnchanged(): void
    {
        ScheduleServer::queueFixture('indico.ics');
        $conference = $this->importer()->createConference(ScheduleServer::URL, 60);

        // Indico sets DTSTAMP to the time of the download.
        ScheduleServer::queueFixture('indico.ics', ['DTSTAMP:20261213T150400Z' => 'DTSTAMP:20261214T080000Z']);
        $import = $this->importer()->import($conference, ImportTrigger::Scheduled);

        self::assertSame(ImportStatus::Unchanged, $import->getStatus());
    }

    public function testSlugsAreUnique(): void
    {
        ScheduleServer::queueFixture('example.xml');
        ScheduleServer::queueFixture('example.xml');

        $this->importer()->createConference(ScheduleServer::URL, 60);
        $second = $this->importer()->createConference(ScheduleServer::URL.'?again', 60);

        self::assertSame('excamp26-2', $second->getSlug());
    }

    public function testCreateConferenceStoresNothingOnError(): void
    {
        ScheduleServer::queue(new MockResponse('Not found', ['http_code' => 404]));

        try {
            $this->importer()->createConference(ScheduleServer::URL, 60);
            self::fail('An exception was expected.');
        } catch (ScheduleFetchException $e) {
            self::assertSame('The server answered with HTTP status 404.', $e->getMessage());
        }

        self::assertCount(0, $this->entityManager()->getRepository(Conference::class)->findAll());
    }

    public function testCreateConferenceRejectsScheduleWithoutTalks(): void
    {
        ScheduleServer::queueContent('<schedule><version>1</version><conference><title>Empty</title></conference></schedule>');

        $this->expectException(InvalidScheduleException::class);
        $this->expectExceptionMessage('The schedule contains no talks.');

        $this->importer()->createConference(ScheduleServer::URL, 60);
    }

    public function testDetectsChanges(): void
    {
        $conference = $this->createConference();
        ScheduleServer::queueFixture('example.xml', self::CHANGES);

        $import = $this->importer()->import($conference, ImportTrigger::Manual);

        self::assertSame(ImportStatus::Succeeded, $import->getStatus());
        self::assertSame(['created' => 1, 'updated' => 2, 'cancelled' => 1, 'reactivated' => 0, 'unchanged' => 0], $import->getStats());

        $this->entityManager()->clear();
        $talks = $this->talks();
        self::assertCount(4, $talks);

        $opening = $talks['5f3c1e2a-7b8d-4c9e-a0f1-000000000101'];
        self::assertSame(1, $opening->getSequence());
        self::assertSame(TalkState::Scheduled, $opening->getState());

        $cancelled = $talks['5f3c1e2a-7b8d-4c9e-a0f1-000000000102'];
        self::assertSame(TalkState::Cancelled, $cancelled->getState());
        self::assertSame(1, $cancelled->getSequence());

        $changes = $this->changes($opening);
        self::assertCount(1, $changes);
        self::assertSame(TalkChangeType::Updated, $changes[0]->getType());
        self::assertSame([
            'start' => ['old' => '2026-08-14T08:00:00+00:00', 'new' => '2026-08-14T08:30:00+00:00'],
            'abstract' => null,
        ], $changes[0]->getFields());

        $workshopChanges = $this->changes($talks['5f3c1e2a-7b8d-4c9e-a0f1-000000000103']);
        self::assertSame(['persons' => ['old' => ['Carol Example'], 'new' => ['Carol E.']]], $workshopChanges[0]->getFields());

        self::assertSame(TalkChangeType::Cancelled, $this->changes($cancelled)[0]->getType());
        self::assertSame(TalkChangeType::Created, $this->changes($talks['5f3c1e2a-7b8d-4c9e-a0f1-000000000202'])[0]->getType());
    }

    public function testReactivatesTalksThatReappear(): void
    {
        $conference = $this->createConference();
        ScheduleServer::queueFixture('example.xml', ['5f3c1e2a-7b8d-4c9e-a0f1-000000000102' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202']);
        ScheduleServer::queueFixture('example.xml');

        $this->importer()->import($conference, ImportTrigger::Manual);
        $import = $this->importer()->import($conference, ImportTrigger::Manual);

        self::assertSame(1, $import->getStat('reactivated'));
        self::assertSame(1, $import->getStat('cancelled'));

        $this->entityManager()->clear();
        $rails = $this->talks()['5f3c1e2a-7b8d-4c9e-a0f1-000000000102'];
        self::assertSame(TalkState::Scheduled, $rails->getState());
        self::assertSame(2, $rails->getSequence());
    }

    public function testSkipsUnchangedSchedule(): void
    {
        $conference = $this->createConference();
        ScheduleServer::queueFixture('example.xml');

        $import = $this->importer()->import($conference, ImportTrigger::Scheduled);

        self::assertSame(ImportStatus::Unchanged, $import->getStatus());
        self::assertSame(ImportTrigger::Scheduled, $import->getTrigger());
    }

    public function testSendsConditionalRequest(): void
    {
        $conference = $this->createConference(['ETag' => '"v1"', 'Last-Modified' => 'Fri, 07 Aug 2026 10:00:00 GMT']);
        ScheduleServer::queue(new MockResponse('', ['http_code' => 304]));

        $import = $this->importer()->import($conference, ImportTrigger::Scheduled);

        self::assertSame(ImportStatus::Unchanged, $import->getStatus());
        $headers = ScheduleServer::requests()[1]['headers'];
        self::assertContains('If-None-Match: "v1"', $headers);
        self::assertContains('If-Modified-Since: Fri, 07 Aug 2026 10:00:00 GMT', $headers);
    }

    public function testForcedImportIgnoresCacheValidators(): void
    {
        $conference = $this->createConference(['ETag' => '"v1"']);
        ScheduleServer::queueFixture('example.xml');

        $import = $this->importer()->import($conference, ImportTrigger::Manual, force: true);

        self::assertSame(ImportStatus::Succeeded, $import->getStatus());
        self::assertSame(3, $import->getStat('unchanged'));
        self::assertEmpty(array_filter(ScheduleServer::requests()[1]['headers'], static fn (string $h): bool => str_starts_with($h, 'If-')));
    }

    public function testRecordsFailedImport(): void
    {
        $conference = $this->createConference();
        $lastSuccess = $conference->getLastSuccessfulImportAt();
        ScheduleServer::queueContent('Gateway timeout, try again later');

        $import = $this->importer()->import($conference, ImportTrigger::Scheduled);

        self::assertSame(ImportStatus::Failed, $import->getStatus());
        self::assertSame('The file is neither a schedule.xml, a schedule.json nor an iCalendar file.', $import->getError());
        self::assertEquals($lastSuccess, $conference->getLastSuccessfulImportAt());
        self::assertNotNull($conference->getLastImportAt());
    }

    public function testEmptyScheduleDoesNotCancelTalks(): void
    {
        $conference = $this->createConference();
        $content = (string) preg_replace('#<day .*</day>#s', '', ScheduleServer::fixture('example.xml'));
        ScheduleServer::queueContent($content);

        $import = $this->importer()->import($conference, ImportTrigger::Scheduled);

        self::assertSame(ImportStatus::Failed, $import->getStatus());
        self::assertSame('The schedule contains no talks.', $import->getError());
        $this->entityManager()->clear();
        foreach ($this->talks() as $talk) {
            self::assertSame(TalkState::Scheduled, $talk->getState());
        }
    }

    /**
     * @param array<string, string> $headers
     */
    private function createConference(array $headers = []): Conference
    {
        ScheduleServer::queueFixture('example.xml', headers: $headers);

        return $this->importer()->createConference(ScheduleServer::URL, 60);
    }

    public function testRoomsAreFoundOnTheC3navMapByName(): void
    {
        ScheduleServer::queueFixture('example.xml');
        $conference = $this->importer()->createConference(ScheduleServer::URL, 60);
        $conference->setC3navUrl('https://map.example.org');

        // Also if the schedule has not changed. Hall B is not unique.
        ScheduleServer::queueFixture('example.xml');
        $this->queueLocations(['title' => ' hall a', 'effective_slug' => 'a'], ['title' => 'Hall B', 'effective_slug' => 'b1'], ['title' => 'Hall B', 'effective_slug' => 'b2'], ['title' => null]);
        self::assertSame(ImportStatus::Unchanged, $this->importer()->import($conference, ImportTrigger::Manual)->getStatus());
        $request = ScheduleServer::requests()[2];
        self::assertSame('https://map.example.org/api/v2/map/locations/?searchable=true', $request['url']);
        self::assertContains('X-API-Key: anonymous', $request['headers']);
        self::assertSame([
            'Hall A' => 'https://map.example.org/l/a/',
            'Hall B' => 'https://map.example.org/l/8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a02/',
        ], $this->mapUrls());

        // A map that cannot be read neither fails the import nor loses links.
        ScheduleServer::queueFixture('example.xml', self::CHANGES);
        ScheduleServer::queue(new MockResponse('', ['http_code' => 503]));
        self::assertSame(ImportStatus::Succeeded, $this->importer()->import($conference, ImportTrigger::Manual)->getStatus());
        self::assertSame('https://map.example.org/l/a/', $this->mapUrls()['Hall A']);
        ScheduleServer::queueFixture('example.xml', self::CHANGES);
        ScheduleServer::queueContent('{"detail": "no list"}');
        $this->importer()->import($conference, ImportTrigger::Manual);
        self::assertSame('https://map.example.org/l/a/', $this->mapUrls()['Hall A']);

        // Locations can be renamed; slugs that do not fit into a link are ignored.
        ScheduleServer::queueFixture('example.xml', self::CHANGES);
        $this->queueLocations(['title' => 'Hall A', 'effective_slug' => 'a/../b'], ['title' => 'Hall B', 'effective_slug' => 'a:12']);
        $this->importer()->import($conference, ImportTrigger::Manual);
        self::assertSame([
            'Hall A' => 'https://map.example.org/l/8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01/',
            'Hall B' => 'https://map.example.org/l/a:12/',
        ], $this->mapUrls());
    }

    /**
     * @param array<string, string|null> ...$locations
     */
    private function queueLocations(array ...$locations): void
    {
        ScheduleServer::queueContent(json_encode($locations, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, string|null> by room name
     */
    private function mapUrls(): array
    {
        $urls = [];
        foreach ($this->entityManager()->getRepository(Room::class)->findBy([], ['name' => 'ASC']) as $room) {
            $this->entityManager()->refresh($room);
            $urls[$room->getName()] = $room->getMapUrl();
        }

        return $urls;
    }

    private function importer(): ScheduleImporter
    {
        return self::getContainer()->get(ScheduleImporter::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * @return array<string, Talk>
     */
    private function talks(): array
    {
        $talks = [];
        foreach ($this->entityManager()->getRepository(Talk::class)->findAll() as $talk) {
            $talks[$talk->getGuid()->toRfc4122()] = $talk;
        }

        return $talks;
    }

    /**
     * @return list<TalkChange>
     */
    private function changes(Talk $talk): array
    {
        return $this->entityManager()->getRepository(TalkChange::class)->findBy(['talk' => $talk]);
    }
}
