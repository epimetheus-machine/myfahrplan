<?php

namespace App\Tests\Controller;

use App\Entity\Conference;
use App\Entity\ImportTrigger;
use App\Entity\MarkLevel;
use App\Entity\Talk;
use App\Entity\TalkMark;
use App\Entity\TalkTag;
use App\Entity\User;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Sabre\VObject\Component;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Property;
use Sabre\VObject\Reader;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CalendarControllerTest extends WebTestCase
{
    use AccountFactoryTrait;

    private const string OPENING = '5f3c1e2a-7b8d-4c9e-a0f1-000000000101';
    private const string RAILS = '5f3c1e2a-7b8d-4c9e-a0f1-000000000102';
    private const string SOLDERING = '5f3c1e2a-7b8d-4c9e-a0f1-000000000103';

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testCreateFeedOnAccountPage(): void
    {
        $client = $this->createLoggedInClient();

        $client->request('GET', '/account/calendar');
        self::assertSelectorTextContains('#calendar', 'Your feed is off.');

        $client->submitForm('Create feed URL');
        self::assertResponseRedirects('/account/calendar');
        $crawler = $client->followRedirect();

        $url = (string) $crawler->filter('#calendar-url')->attr('value');
        self::assertMatchesRegularExpression('#^http://localhost/ical/[A-Za-z0-9_-]{43}/plan\.ics$#', $url);
        self::assertSelectorExists('#calendar a[href="'.str_replace('http://', 'webcal://', $url).'"]');
        self::assertSelectorExists('#calendar button[data-copy="calendar-url"][title="Copy"]');
        self::assertSelectorTextContains('#calendar', 'Your feed is on.');

        // The URL is only shown once, and the token itself is not stored.
        $client->request('GET', '/account/calendar');
        self::assertSelectorNotExists('#calendar-url');
        $user = self::findUser('ada@example.org');
        self::assertNotNull($user);
        self::assertTrue($user->hasCalendarFeed());
        self::assertStringNotContainsString(basename(\dirname($url)), (string) json_encode((array) $user));

        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/calendar; charset=utf-8');
    }

    public function testFeedContainsMarkedTalks(): void
    {
        $client = $this->createLoggedInClient();
        $this->importConference();
        $this->mark(self::OPENING, MarkLevel::Attending, ['must see']);
        $this->mark(self::RAILS, MarkLevel::Maybe);
        $this->mark(self::SOLDERING, MarkLevel::WatchLater);
        $url = $this->createFeed($client);

        $calendar = $this->fetch($client, $url);
        self::assertSame('myFahrplan', self::value($calendar, 'X-WR-CALNAME'));
        self::assertSame([self::OPENING, self::RAILS], $this->uids($calendar));

        $opening = $this->event($calendar, self::OPENING);
        self::assertSame('Opening Ceremony', self::value($opening, 'SUMMARY'));
        self::assertSame('20260814T080000Z', self::value($opening, 'DTSTART'));
        self::assertSame('20260814T083000Z', self::value($opening, 'DTEND'));
        self::assertSame('CONFIRMED', self::value($opening, 'STATUS'));
        self::assertSame('OPAQUE', self::value($opening, 'TRANSP'));
        self::assertSame('Hall A (excamp26)', self::value($opening, 'LOCATION'));
        self::assertSame(['Community', 'must see'], self::property($opening, 'CATEGORIES')?->getParts());
        self::assertSame('http://localhost/conferences/excamp26/talks/'.self::OPENING, self::value($opening, 'URL'));
        self::assertStringContainsString('Speakers: Alice Example', (string) self::value($opening, 'DESCRIPTION'));
        self::assertStringContainsString('Your mark: attending', (string) self::value($opening, 'DESCRIPTION'));
        self::assertStringContainsString('Welcome to Example Camp.', (string) self::value($opening, 'DESCRIPTION'));
        self::assertNull(self::component($opening, 'VALARM'));

        self::assertSame('TENTATIVE', self::value($this->event($calendar, self::RAILS), 'STATUS'));
    }

    public function testFeedOptions(): void
    {
        $client = $this->createLoggedInClient();
        $this->importConference();
        $this->mark(self::OPENING, MarkLevel::Attending);
        $this->mark(self::SOLDERING, MarkLevel::WatchLater);
        $url = $this->createFeed($client);

        $calendar = $this->fetch($client, $url.'?level=watch_later');
        self::assertSame([self::SOLDERING], $this->uids($calendar));
        self::assertSame('TRANSPARENT', self::value($this->event($calendar, self::SOLDERING), 'TRANSP'));

        self::assertSame([self::OPENING, self::SOLDERING], $this->uids($this->fetch($client, $url.'?level=attending,watch_later')));

        $calendar = $this->fetch($client, $url.'?conference=excamp26');
        self::assertSame([self::OPENING], $this->uids($calendar));
        self::assertSame('Example Camp 2026 – myFahrplan', self::value($calendar, 'X-WR-CALNAME'));
        self::assertSame([], $this->uids($this->fetch($client, $url.'?conference=other')));

        $alarm = self::component($this->event($this->fetch($client, $url.'?alarm=15'), self::OPENING), 'VALARM');
        self::assertNotNull($alarm);
        self::assertSame('-PT15M', self::value($alarm, 'TRIGGER'));
        self::assertSame('DISPLAY', self::value($alarm, 'ACTION'));

        // Invalid values fall back to the defaults.
        $calendar = $this->fetch($client, $url.'?level=all&alarm=-5');
        self::assertSame([self::OPENING], $this->uids($calendar));
        self::assertNull(self::component($this->event($calendar, self::OPENING), 'VALARM'));
    }

    public function testCancelledTalksStayInTheFeed(): void
    {
        $client = $this->createLoggedInClient();
        $conference = $this->importConference();
        $this->mark(self::RAILS, MarkLevel::Attending);
        $url = $this->createFeed($client);
        $before = $this->event($this->fetch($client, $url), self::RAILS);

        ScheduleServer::queueFixture('example.xml', [self::RAILS => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202']);
        $conference = self::entityManager()->find(Conference::class, $conference->getId());
        self::assertNotNull($conference);
        self::getContainer()->get(ScheduleImporter::class)->import($conference, ImportTrigger::Manual);

        $after = $this->event($this->fetch($client, $url.'?alarm=10'), self::RAILS);
        self::assertSame('CANCELLED', self::value($after, 'STATUS'));
        self::assertGreaterThan((int) self::value($before, 'SEQUENCE'), (int) self::value($after, 'SEQUENCE'));
        self::assertNull(self::component($after, 'VALARM'));
    }

    public function testFeedIsCachedWithEtag(): void
    {
        $client = $this->createLoggedInClient();
        $url = $this->createFeed($client);

        $client->request('GET', $url);
        $etag = (string) $client->getResponse()->headers->get('ETag');
        self::assertNotSame('', $etag);
        self::assertResponseHeaderSame('Cache-Control', 'no-cache, private');

        $client->request('GET', $url, server: ['HTTP_IF_NONE_MATCH' => $etag]);
        self::assertResponseStatusCodeSame(304);
    }

    public function testFeedWorksWithoutLogin(): void
    {
        $client = $this->createLoggedInClient();
        $url = $this->createFeed($client);
        $client->getCookieJar()->clear();

        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseNotHasCookie('MOCKSESSID');
    }

    public function testRotateAndDisable(): void
    {
        $client = $this->createLoggedInClient();
        $first = $this->createFeed($client);

        $client->request('GET', '/account/calendar');
        $client->submitForm('Create new URL');
        $second = (string) $client->followRedirect()->filter('#calendar-url')->attr('value');
        self::assertNotSame($first, $second);

        $client->request('GET', $first);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', $second);
        self::assertResponseIsSuccessful();

        $client->request('GET', '/account/calendar');
        $client->submitForm('Turn off feed');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Your calendar feed has been turned off.');
        self::assertSelectorTextContains('#calendar', 'Your feed is off.');

        $client->request('GET', $second);
        self::assertResponseStatusCodeSame(404);
    }

    public function testUnknownTokens(): void
    {
        $client = self::createClient();

        $client->request('GET', '/ical/'.str_repeat('a', 43).'/plan.ics');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/ical/short/plan.ics');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAccountActionsRequireCsrfToken(): void
    {
        $client = $this->createLoggedInClient();

        $client->request('POST', '/account/calendar', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
    }

    private function createLoggedInClient(): KernelBrowser
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser());

        return $client;
    }

    private function importConference(): Conference
    {
        ScheduleServer::queueFixture('example.xml');

        return self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);
    }

    /**
     * @param list<string> $tags
     */
    private function mark(string $guid, MarkLevel $level, array $tags = []): void
    {
        $entityManager = self::entityManager();
        $user = self::findUser('ada@example.org');
        $talk = $entityManager->getRepository(Talk::class)->findOneBy(['guid' => $guid]);
        self::assertInstanceOf(User::class, $user);
        self::assertNotNull($talk);

        $now = new \DateTimeImmutable();
        $entityManager->persist(new TalkMark($user, $talk, $level, $now));
        foreach ($tags as $tag) {
            $entityManager->persist(new TalkTag($user, $talk, $tag, $now));
        }
        $entityManager->flush();
    }

    private function createFeed(KernelBrowser $client): string
    {
        $client->request('GET', '/account/calendar');
        $client->submitForm('Create feed URL');

        return (string) $client->followRedirect()->filter('#calendar-url')->attr('value');
    }

    private function fetch(KernelBrowser $client, string $url): VCalendar
    {
        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $calendar = Reader::read((string) $client->getResponse()->getContent());
        self::assertInstanceOf(VCalendar::class, $calendar);
        $warnings = array_map(static fn (array $warning): string => (string) $warning['message'], $calendar->validate());
        // RFC 5545 asks for at least one component, but calendar apps accept empty feeds.
        $warnings = array_values(array_diff($warnings, ['An iCalendar object must have at least 1 component.']));
        self::assertSame([], $warnings, 'The calendar is valid.');

        return $calendar;
    }

    /**
     * @return list<string>
     */
    private function uids(VCalendar $calendar): array
    {
        return array_map(static fn (VEvent $event): string => (string) self::value($event, 'UID'), array_values($calendar->select('VEVENT')));
    }

    private function event(VCalendar $calendar, string $uid): VEvent
    {
        foreach ($calendar->select('VEVENT') as $event) {
            if ($event instanceof VEvent && $uid === self::value($event, 'UID')) {
                return $event;
            }
        }

        self::fail('No event with UID '.$uid);
    }

    private static function property(Component $component, string $name): ?Property
    {
        $nodes = $component->select($name);
        $node = reset($nodes);

        return $node instanceof Property ? $node : null;
    }

    private static function value(Component $component, string $name): ?string
    {
        $property = self::property($component, $name);

        return null === $property ? null : (string) $property;
    }

    private static function component(Component $component, string $name): ?Component
    {
        $nodes = $component->select($name);
        $node = reset($nodes);

        return $node instanceof Component ? $node : null;
    }
}
