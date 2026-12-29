<?php

namespace App\Tests\Controller;

use App\Entity\Conference;
use App\Entity\HiddenRoom;
use App\Entity\ImportTrigger;
use App\Entity\MarkLevel;
use App\Entity\Room;
use App\Entity\ScheduleSeen;
use App\Entity\Talk;
use App\Entity\TalkMark;
use App\Entity\TalkWatch;
use App\Entity\User;
use App\Entity\WatchKind;
use App\Schedule\Model\ParsedTalk;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;

final class ScheduleControllerTest extends WebTestCase
{
    use AccountFactoryTrait;
    use ClockSensitiveTrait;

    private const string SCHEDULE = '/conferences/excamp26';
    private const string OPENING = '/conferences/excamp26/talks/5f3c1e2a-7b8d-4c9e-a0f1-000000000101';
    private const string SOLDERING = '/conferences/excamp26/talks/5f3c1e2a-7b8d-4c9e-a0f1-000000000103';

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testAnonymousUsersAreSentToLogin(): void
    {
        $client = self::createClient();

        $client->request('GET', self::SCHEDULE);
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testDashboardListsConferences(): void
    {
        [$client] = $this->setUpConference();

        $client->request('GET', '/conferences');
        self::assertSelectorTextContains('.conference-list a[href="'.self::SCHEDULE.'"]', 'Example Camp 2026');
        self::assertSelectorTextContains('.conference-list', '3 talks');
    }

    public function testScheduleListsTalksByDay(): void
    {
        [$client] = $this->setUpConference();

        $crawler = $client->request('GET', self::SCHEDULE);
        self::assertResponseIsSuccessful();
        self::assertSame(['Friday, August 14, 2026', 'Saturday, August 15, 2026'], $crawler->filter('.day-heading')->each(static fn ($node): string => $node->text()));
        self::assertSelectorCount(3, '.talk-row');

        $first = $crawler->filter('.talk-row')->first();
        // Times are shown in the conference's time zone.
        self::assertStringStartsWith('10:00 10:30', $first->filter('.talk-time')->text());
        self::assertSame('Opening Ceremony', $first->filter('.talk-title a')->text());
        self::assertStringContainsString('Alice Example', $first->text());
        self::assertStringContainsString('Hall A · Community · EN', $first->text());
        self::assertSelectorTextContains('[role="status"]', '3 talks of 3');
        // Only an explicit "no recording" shows: the opening will be recorded, the rails talk does not say.
        self::assertSame(['Soldering Workshop'], $crawler->filter('.talk-row:has(.no-recording[aria-label="Will not be recorded"]) .talk-title a')->each(static fn ($node): string => $node->text()));
        // Separated like the other parts.
        self::assertStringContainsString('Hall A · Hardware · EN · <span class="no-recording', (string) $client->getResponse()->getContent());
    }

    public function testTalkAfterMidnightStaysOnItsConferenceDay(): void
    {
        [$client] = $this->setUpConference(['<date>2026-08-14T11:00:00+02:00</date>' => '<date>2026-08-15T01:00:00+02:00</date>']);

        $crawler = $client->request('GET', self::SCHEDULE);

        self::assertStringContainsString('Mapping the Rails', $crawler->filter('section')->first()->text());
    }

    public function testFilters(): void
    {
        [$client] = $this->setUpConference();
        $hallB = self::entityManager()->getRepository(Room::class)->findOneBy(['name' => 'Hall B']);
        self::assertNotNull($hallB);

        $this->assertTitles($client, ['room' => $hallB->getId()->toRfc4122()], ['Mapping the Rails']);
        $this->assertTitles($client, ['day' => '2026-08-15'], ['Soldering Workshop']);
        $this->assertTitles($client, ['track' => 'Science'], ['Mapping the Rails']);
        $this->assertTitles($client, ['q' => 'carol'], ['Mapping the Rails', 'Soldering Workshop']);
        $this->assertTitles($client, ['q' => 'nothing like this'], []);
        self::assertSelectorTextContains('main', 'No talks match the filter.');
        // Also in the abstract and the description, as the placeholder says.
        self::assertSame('Title, speaker, track, abstract or description', $client->getCrawler()->filter('#filter-q')->attr('placeholder'));
        $this->assertTitles($client, ['q' => 'blinking badge'], ['Soldering Workshop']);
        $this->assertTitles($client, ['q' => 'next two days'], ['Opening Ceremony']);

        // Invalid values are ignored.
        $this->assertTitles($client, ['room' => 'nope', 'day' => 'tomorrow', 'mark' => 'all of them'], ['Opening Ceremony', 'Mapping the Rails', 'Soldering Workshop']);
    }

    public function testLanguageFilter(): void
    {
        [$client] = $this->setUpConference();
        $connection = self::entityManager()->getConnection();
        $connection->executeStatement("UPDATE talk SET language = 'DE' WHERE title = 'Mapping the Rails'");

        $crawler = $this->assertTitles($client, ['language' => 'de'], ['Mapping the Rails']);
        self::assertSame(['All', 'DE', 'EN'], $crawler->filter('#filter-language option')->each(static fn ($node): string => $node->text()));
        self::assertSame('de', $crawler->filter('#filter-language option[selected]')->attr('value'));
        // Codes are compared without case.
        $this->assertTitles($client, ['language' => 'EN'], ['Opening Ceremony', 'Soldering Workshop']);

        // Without languages in the schedule, there is nothing to choose.
        $connection->executeStatement('UPDATE talk SET language = NULL');
        $client->request('GET', self::SCHEDULE);
        self::assertSelectorExists('#filter-language[disabled]');
        self::assertSelectorTextContains('#filter-language-help', 'This schedule gives no languages.');
    }

    public function testMainStages(): void
    {
        [$client, $user] = $this->setUpConference();

        // Without main stages, there is nothing to narrow.
        $this->assertTitles($client, [], ['Opening Ceremony', 'Mapping the Rails', 'Soldering Workshop']);
        self::assertSelectorNotExists('#main-stages');

        $rooms = self::entityManager()->getRepository(Room::class);
        $hallA = $rooms->findOneBy(['name' => 'Hall A']);
        $hallB = $rooms->findOneBy(['name' => 'Hall B']);
        self::assertNotNull($hallA);
        self::assertNotNull($hallB);
        $hallA->setMainStage(true);
        $talk = self::entityManager()->getRepository(Talk::class)->findOneBy(['title' => 'Mapping the Rails']);
        self::assertNotNull($talk);
        self::entityManager()->persist(new TalkMark($user, $talk, MarkLevel::Maybe, new \DateTimeImmutable()));
        self::entityManager()->flush();

        // With main stages, the schedule starts on them, showing how many talks there are in all.
        $crawler = $this->assertTitles($client, [], ['Opening Ceremony', 'Soldering Workshop']);
        self::assertSelectorTextContains('[role="status"]', '2 talks of 3');
        $switch = $crawler->filter('form.main-stages-form input#main-stages[role="switch"]');
        self::assertNotNull($switch->attr('checked'));
        self::assertSelectorTextContains('label[for="main-stages"]', 'Main stages only');

        // A link can ask for all rooms, without changing the choice.
        $crawler = $this->assertTitles($client, ['stages' => 'all'], ['Opening Ceremony', 'Mapping the Rails', 'Soldering Workshop']);
        self::assertStringContainsString('stages=all', (string) $crawler->filter('.day-tabs .nav-link')->last()->attr('href'));
        $this->assertTitles($client, [], ['Opening Ceremony', 'Soldering Workshop']);

        // Switched off, the choice is kept the next time.
        $client->followRedirects();
        $crawler = $this->assertTitles($client, ['stages' => 'all', 'view' => 'timeline', 'remember' => 'stages'], []);
        self::assertSame('http://localhost'.self::SCHEDULE.'?view=timeline', $crawler->getUri());
        self::assertCount(3, $crawler->filter('.timeline-item'));
        self::assertNull($crawler->filter('#main-stages')->attr('checked'));
        // The form of the switch keeps the other parameters, and sends "all" when unchecked.
        $form = $crawler->filter('form.main-stages-form');
        self::assertSame(['view', 'stages', 'remember', 'stages'], $form->filter('input[name]')->each(static fn ($node): string => (string) $node->attr('name')));
        $this->assertTitles($client, [], ['Opening Ceremony', 'Mapping the Rails', 'Soldering Workshop']);
        // For this conference only.
        self::assertNull($client->getCookieJar()->get('schedule_stages', '/conferences/other'));
        $this->assertTitles($client, ['stages' => 'main', 'remember' => 'stages'], ['Opening Ceremony', 'Soldering Workshop']);

        // A chosen room and the user's own talks are shown anyway, without the switch.
        $this->assertTitles($client, ['room' => $hallB->getId()->toRfc4122()], ['Mapping the Rails']);
        self::assertSelectorNotExists('#main-stages');
        $this->assertTitles($client, ['mark' => 'marked'], ['Mapping the Rails']);
        self::assertSelectorNotExists('#main-stages');
        $this->assertTitles($client, ['mark' => 'unmarked'], ['Opening Ceremony', 'Soldering Workshop']);
    }

    public function testHideRooms(): void
    {
        [$client, $user, $conference] = $this->setUpConference();
        $rooms = self::entityManager()->getRepository(Room::class);
        $hallA = $rooms->findOneBy(['name' => 'Hall A']);
        $hallB = $rooms->findOneBy(['name' => 'Hall B']);
        self::assertNotNull($hallA);
        self::assertNotNull($hallB);
        $hallAId = $hallA->getId()->toRfc4122();
        $hallBId = $hallB->getId()->toRfc4122();
        $client->followRedirects();

        // All rooms are shown at first; also without main stages, there is the gear.
        $crawler = $this->assertTitles($client, ['track' => 'Science'], ['Mapping the Rails']);
        self::assertSelectorNotExists('#main-stages');
        self::assertSelectorTextSame('.rooms-button', 'Choose rooms');
        self::assertSame(['Hall A', 'Hall B'], $crawler->filter('#rooms-dialog .check[checked] + label')->each(static fn ($node): string => $node->text()));

        // Unchecked, the room is hidden, on the page the form was on.
        $form = $crawler->filter('#rooms-form')->form();
        $values = $form->getPhpValues();
        $values['rooms'][$hallBId] = '0';
        $crawler = $client->request('POST', $form->getUri(), $values);
        self::assertSame('http://localhost'.self::SCHEDULE.'?track=Science', $crawler->getUri());
        self::assertSelectorNotExists('.talk-row');
        $crawler = $this->assertTitles($client, [], ['Opening Ceremony', 'Soldering Workshop']);
        self::assertSelectorTextSame('.rooms-button', 'Choose rooms 1 hidden');
        self::assertSelectorTextContains('[role="status"]', '2 talks of 3');
        self::assertSame(['Hall A'], $crawler->filter('#rooms-dialog .check[checked] + label')->each(static fn ($node): string => $node->text()));

        // Asked for, its talks are shown, without the gear.
        $this->assertTitles($client, ['room' => $hallBId], ['Mapping the Rails']);
        self::assertSelectorNotExists('.rooms-button');
        $this->assertTitles($client, ['q' => 'rails'], ['Mapping the Rails']);

        // A room added later is shown, and stays so with a form that doesn't have it yet.
        $conference = self::entityManager()->find(Conference::class, $conference->getId());
        self::assertNotNull($conference);
        $hallC = new Room($conference, 'Hall C', new \DateTimeImmutable());
        self::entityManager()->persist($hallC);
        self::entityManager()->flush();
        $this->addTalk($conference, 'Late Addition', '13:00', 30, $hallC);
        $values['rooms'] = [$hallAId => '0', $hallBId => '0'];
        $client->request('POST', self::SCHEDULE.'/rooms', $values);
        $this->assertTitles($client, [], ['Late Addition']);
        self::assertCount(2, self::entityManager()->getRepository(HiddenRoom::class)->findAll());

        // The user's own talks never hide.
        $hallB = self::entityManager()->find(Room::class, $hallB->getId());
        $this->addTalk($conference, 'My Talk', '14:00', 30, $hallB, $user);
        $this->assertTitles($client, [], ['Late Addition', 'My Talk']);
        $this->assertTitles($client, ['mark' => 'marked'], ['My Talk']);
        self::assertSelectorNotExists('.rooms-button');

        // Nor does it matter to others.
        $grace = self::createUser('grace@example.org', 'Grace');
        $client->loginUser($grace);
        $this->assertTitles($client, [], ['Opening Ceremony', 'Mapping the Rails', 'Late Addition', 'My Talk', 'Soldering Workshop']);

        // Shown again.
        $client->loginUser($user);
        $values['rooms'] = [$hallAId => '1', $hallBId => '1'];
        $client->request('POST', self::SCHEDULE.'/rooms', $values);
        $this->assertTitles($client, [], ['Opening Ceremony', 'Mapping the Rails', 'Late Addition', 'My Talk', 'Soldering Workshop']);
        self::assertCount(0, self::entityManager()->getRepository(HiddenRoom::class)->findAll());
    }

    public function testHiddenRoomsHaveNoNewTalks(): void
    {
        self::mockTime('2026-08-01 10:00:00 UTC');
        [$client, $user, $conference] = $this->setUpConference();
        $client->request('GET', self::SCHEDULE);

        // A day later, there is a new talk in Hall A and one in the new Hall C.
        self::mockTime('2026-08-02 10:00:00 UTC');
        ScheduleServer::queueFixture('example.xml', [
            '5f3c1e2a-7b8d-4c9e-a0f1-000000000102' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202',
            '5f3c1e2a-7b8d-4c9e-a0f1-000000000103' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000203',
            'Hall B' => 'Hall C',
        ]);
        $conference = self::entityManager()->find(Conference::class, $conference->getId());
        self::assertNotNull($conference);
        self::getContainer()->get(ScheduleImporter::class)->import($conference, ImportTrigger::Manual);
        $this->assertTitles($client, ['mark' => 'new'], ['Mapping the Rails', 'Soldering Workshop']);
        // To be chosen here as well, though the main stages switch isn't.
        self::assertSelectorExists('.rooms-button');

        $this->hideRoom($user, 'Hall A');
        $this->assertTitles($client, ['mark' => 'new'], ['Mapping the Rails']);
        self::assertSelectorTextContains('.day-tabs .active .badge', '1');
        self::assertSelectorTextContains('main', 'New room: Hall C.');

        $this->hideRoom($user, 'Hall C');
        $this->assertTitles($client, [], []);
        self::assertSelectorNotExists('.day-tabs a[href$="mark=new"]');
    }

    public function testFahrplanView(): void
    {
        [$client] = $this->setUpConference();

        $crawler = $client->request('GET', self::SCHEDULE.'?day=all&stages=all&view=fahrplan');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('link[href*="fahrplan"][rel="stylesheet"]');
        self::assertSelectorExists('.view-switch a[aria-current="page"][title="Fahrplan"]');
        self::assertSame(['Tag 1', 'Tag 2'], $crawler->filter('.fahrplan .fahrplan-bar')->slice(0, 2)->each(static fn ($node): string => $node->text()));
        self::assertSame(
            ['10:00 CMM 101 Opening Ceremony Alice Example ( → 10:30 ) Gleis 1', '11:00 SCN 102 Mapping the Rails Bob Builder, Carol Example ( → 12:00 ) Gleis 2'],
            $crawler->filter('.fahrplan-row')->slice(0, 2)->each(static fn ($node): string => preg_replace('/\s+/u', ' ', $node->text()) ?? ''),
        );
        self::assertSelectorTextContains('.fahrplan-legend tr', 'CMMCommunity');
        self::assertSelectorTextContains('.fahrplan-legend', 'S-Bahn: kurze Fahrt, höchstens 10 Minuten');
        self::assertSelectorTextContains('.fahrplan-legend', 'Nachtzug: lange Fahrt, mindestens 90 Minuten');
        self::assertSelectorTextContains('.fahrplan-legend', 'Wagenreihung A–Z: Titel nur aus Buchstaben');
        self::assertCount(3, $crawler->filter('.fahrplan-row [title="Wagenreihung A–Z"]'));
        self::assertSelectorNotExists('.fahrplan-row [title="S-Bahn"]');
        // Like a seat with a restricted view: the workshop will not be recorded.
        self::assertSame(['Soldering Workshop'], $crawler->filter('.fahrplan-row:has([title="Eingeschränkte Sicht"]) .fahrplan-destination')->each(static fn ($node): string => $node->text()));
        self::assertSelectorTextContains('.fahrplan-legend', 'Eingeschränkte Sicht: der Vortrag wird nicht aufgezeichnet Not recorded');
        self::assertSame(['Soldering Workshop'], $crawler->filter('.fahrplan-row:has([title="Nachtzug"]) .fahrplan-destination')->each(static fn ($node): string => trim($node->text())));
        // The train category's track.
        self::assertSelectorExists('.fahrplan-row .fahrplan-train b[title="Community"]');
        // The platform's room.
        self::assertSelectorExists('.fahrplan-row .fahrplan-platform[title="Hall A"]');
        self::assertSelectorTextSame('.fahrplan-dates', 'Gültig vom Valid from14.08.2026 – 15.08.2026');
        // The filter form and the tabs keep the view.
        self::assertSelectorExists('form[role="search"] input[name="view"][value="fahrplan"]');
        self::assertStringContainsString('view=fahrplan', (string) $crawler->filter('.day-tabs .nav-link')->last()->attr('href'));

        // A single day.
        $client->request('GET', self::SCHEDULE.'?day=2026-08-15&view=fahrplan');
        self::assertSelectorTextSame('.fahrplan-dates', 'Gültig am Valid on15.08.2026');

        // Other views do not load its stylesheet.
        $client->request('GET', self::SCHEDULE);
        self::assertSelectorNotExists('link[href*="fahrplan"]');
    }

    public function testAbfahrtView(): void
    {
        [$client] = $this->setUpConference();
        // 10:15 in the conference's time zone: the opening runs until 10:30, the next talk starts at 11:00.
        self::mockTime('2026-08-14 08:15:00 UTC');

        // On the now tab, the Fahrplan view is a departure board.
        $crawler = $client->request('GET', self::SCHEDULE.'?day=now&stages=all&view=fahrplan');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('link[href*="abfahrt"][rel="stylesheet"]');
        self::assertSelectorNotExists('link[href*="fahrplan.css"]');
        self::assertSelectorNotExists('.fahrplan');
        self::assertSelectorTextSame('.abfahrt-clock', '10:15');
        // A note for reduced motion, shown by abfahrt.css.
        self::assertSelectorTextContains('.abfahrt-reduced-motion', 'missing the real experience of the German Abfahrttafel');
        self::assertSame(
            ['CMM 101 10:00 Alice Example – Opening Ceremony Abgefahren, Ankunft 10:30 Gleis 1', 'SCN 102 11:00 Bob Builder – Carol Example – Mapping the Rails → 12:00 Gleis 2'],
            $crawler->filter('.abfahrt-row')->each(static fn ($node): string => trim(preg_replace('/\s+/u', ' ', $node->text()) ?? '')),
        );
        self::assertSelectorExists('.abfahrt-row .abfahrt-platform[title="Hall A"]');
        // The opening has departed.
        self::assertSame(['Opening Ceremony'], $crawler->filter('.abfahrt-row.is-departed .abfahrt-destination')->each(static fn ($node): string => $node->text()));
        // The running text, twice for the loop, but read once.
        self::assertSame(1, $crawler->filter('.abfahrt-ticker-text:not([aria-hidden])')->count());
        self::assertStringStartsWith('+++ Datenstand ', $crawler->filter('.abfahrt-ticker-text')->text());
        // A notice only for the 40th Congress.
        self::assertSelectorNotExists('.abfahrt-ticker a');

        // How many talks are running, whatever the filter.
        self::assertStringContainsString('+++ Auf der Konferenz fährt gerade ein Zug.', $crawler->filter('.abfahrt-ticker-text')->text());
        $client->request('GET', self::SCHEDULE.'?day=now&q=nothing&view=fahrplan');
        self::assertStringContainsString('fährt gerade ein Zug.', $client->getCrawler()->filter('.abfahrt-ticker-text')->text());
        // With some rooms as main stages, how many on them.
        $hallA = self::entityManager()->getRepository(Room::class)->findOneBy(['name' => 'Hall A']);
        self::assertNotNull($hallA);
        $hallA->setMainStage(true);
        self::entityManager()->flush();
        $client->request('GET', self::SCHEDULE.'?day=now&stages=all&view=fahrplan');
        self::assertStringContainsString('fährt gerade ein Zug, davon 1 im Hauptprogramm.', $client->getCrawler()->filter('.abfahrt-ticker-text')->text());

        // Between talks: no departures, but the board and its heads stay.
        self::mockTime('2026-08-14 12:30:00 UTC');
        $client->request('GET', self::SCHEDULE.'?day=now&stages=all&view=fahrplan');
        self::assertSelectorNotExists('.abfahrt-row');
        self::assertSelectorExists('.abfahrt-heads');
        self::assertSelectorTextSame('.abfahrt-empty', 'Keine Abfahrten gefunden Aktuell liegen keine Informationen zu geplanten Abfahrten innerhalb der nächsten Stunde vor. Bitte versuchen Sie es später erneut.');
        self::assertSelectorTextNotContains('main', 'No talks are running right now');
        self::assertSelectorTextContains('.abfahrt-ticker-text', 'Auf der Konferenz fahren gerade keine Züge.');
        // Before the conference, too, over the hours loaded.
        self::mockTime('2026-07-14 06:30:00 UTC');
        $client->request('GET', self::SCHEDULE.'?day=now&hours=2&stages=all&view=fahrplan');
        self::assertSelectorTextContains('.abfahrt-empty', 'innerhalb der nächsten 2 Stunden');
        self::assertSelectorTextNotContains('main', 'The first talk starts');
        // Before the workshop, which will not be recorded.
        self::mockTime('2026-08-15 11:30:00 UTC');
        $crawler = $client->request('GET', self::SCHEDULE.'?day=now&stages=all&view=fahrplan');
        self::assertSame(['Soldering Workshop'], $crawler->filter('.abfahrt-row:has(.abfahrt-symbol[title="Eingeschränkte Sicht"]) .abfahrt-destination')->each(static fn ($node): string => $node->text()));
        self::mockTime('2026-08-14 08:15:00 UTC');

        // A cancelled talk, shown because it is marked, is in the running text.
        $client->submit($client->request('GET', self::SCHEDULE.'?q=rails&stages=all')->filter('.talk-row button[value="maybe"]')->form());
        ScheduleServer::queueFixture('example.xml', ['5f3c1e2a-7b8d-4c9e-a0f1-000000000102' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202']);
        $conference = self::entityManager()->getRepository(Conference::class)->findOneBy(['slug' => 'excamp26']);
        self::assertNotNull($conference);
        self::getContainer()->get(ScheduleImporter::class)->import($conference, ImportTrigger::Manual);
        $crawler = $client->request('GET', self::SCHEDULE.'?day=now&stages=all&view=fahrplan');
        self::assertSelectorTextContains('.abfahrt-row.is-cancelled', 'Fällt aus');
        self::assertStringEndsWith('+++ SCN 102 nach Mapping the Rails fällt heute aus', $crawler->filter('.abfahrt-ticker-text')->text());
    }

    public function testAbfahrtNoticeAtTheCongress(): void
    {
        [$client] = $this->setUpConference(['<acronym>excamp26</acronym>' => '<acronym>40c3</acronym>']);
        self::mockTime('2026-08-14 08:15:00 UTC');

        $client->request('GET', '/conferences/40c3?day=now&view=fahrplan');
        self::assertSelectorTextSame('.abfahrt-ticker-text:not([aria-hidden]) a[href="https://events.ccc.de/congress/2026/infos/guide-moving.de/"]', 'Fahrradmitnahme nicht gestattet');
        // The copy for the loop is out of the tab order.
        self::assertSelectorExists('.abfahrt-ticker-text[aria-hidden] a[tabindex="-1"]');
    }

    public function testDayTabs(): void
    {
        [$client] = $this->setUpConference();

        $crawler = $client->request('GET', self::SCHEDULE.'?q=carol&view=timeline');
        $tabs = $crawler->filter('.day-tabs .nav-link');
        self::assertSame(['All', 'Mine', 'Now', 'Upcoming', 'Fri, 14 Aug', 'Sat, 15 Aug'], $tabs->each(static fn ($node): string => $node->text()));
        // Outside the conference, all days are shown.
        self::assertSelectorTextSame('.day-tabs .nav-link.active[aria-current="page"]', 'All');
        // The tabs keep the other filters and the view.
        self::assertSame(self::SCHEDULE.'?day=2026-08-15&q=carol&view=timeline', $tabs->eq(5)->attr('href'));
        self::assertSame(self::SCHEDULE.'?mark=marked&q=carol&view=timeline', $tabs->eq(1)->attr('href'));
        self::assertSelectorNotExists('#filter-day option[selected]');

        $crawler = $client->request('GET', self::SCHEDULE.'?day=all&mark=marked&q=carol');
        self::assertSelectorTextSame('.day-tabs .nav-link.active', 'Mine');
        self::assertSelectorExists('details.schedule-filter[open]');
        $tabs = $crawler->filter('.day-tabs .nav-link');
        // All and the days leave the marked talks.
        self::assertSame(self::SCHEDULE.'?q=carol', $tabs->eq(0)->attr('href'));
        self::assertSame(self::SCHEDULE.'?day=2026-08-14&q=carol', $tabs->eq(4)->attr('href'));

        // The tab alone doesn't open the filter.
        $client->request('GET', self::SCHEDULE.'?day=all&mark=marked');
        self::assertSelectorNotExists('details.schedule-filter[open]');

        // Another mark filter is kept by All and the days.
        $client->request('GET', self::SCHEDULE.'?day=all&mark=maybe');
        self::assertSelectorTextSame('.day-tabs .nav-link.active', 'All');
        self::assertSelectorExists('.day-tabs a[href="'.self::SCHEDULE.'?mark=maybe"]');
        self::assertSelectorExists('.day-tabs a[href="'.self::SCHEDULE.'?day=2026-08-14&mark=maybe"]');

        // Marked chosen in the filter form on a day is kept by the other days.
        $client->request('GET', self::SCHEDULE.'?day=2026-08-14&mark=marked');
        self::assertSelectorTextSame('.day-tabs .nav-link.active', 'Fri, 14 Aug');
        self::assertSelectorExists('.day-tabs a[href="'.self::SCHEDULE.'?day=2026-08-15&mark=marked"]');
        // All leads to all talks, not to Mine.
        self::assertSame(self::SCHEDULE, $client->getCrawler()->filter('.day-tabs .nav-link')->first()->attr('href'));
    }

    public function testUpcomingTab(): void
    {
        [$client] = $this->setUpConference();

        // Before the conference, nothing has started.
        self::mockTime('2026-08-01 10:00:00 UTC');
        $crawler = $this->assertTitles($client, ['day' => 'upcoming'], ['Opening Ceremony', 'Mapping the Rails', 'Soldering Workshop']);
        self::assertSelectorTextSame('.day-tabs .nav-link.active', 'Upcoming');
        self::assertSame('upcoming', $crawler->filter('#filter-day option[selected]')->attr('value'));

        // A running talk has started, also right at its start (10:00 in the conference's time zone).
        self::mockTime('2026-08-14 08:00:00 UTC');
        $this->assertTitles($client, ['day' => 'upcoming'], ['Mapping the Rails', 'Soldering Workshop']);
        self::assertSelectorTextContains('[role="status"]', '2 talks of 3');
        $this->assertTitles($client, ['day' => 'upcoming', 'q' => 'rails'], ['Mapping the Rails']);
        foreach (['timeline' => '.timeline-item', 'fahrplan' => '.fahrplan-row'] as $view => $selector) {
            $client->request('GET', self::SCHEDULE.'?day=upcoming&view='.$view);
            self::assertSelectorCount(2, $selector);
        }

        self::mockTime('2026-08-16 10:00:00 UTC');
        $this->assertTitles($client, ['day' => 'upcoming'], []);
        self::assertSelectorTextContains('main', 'No more talks are coming up.');
        $this->assertTitles($client, ['day' => 'upcoming', 'q' => 'rails'], []);
        self::assertSelectorTextContains('main', 'No talks match the filter.');
    }

    public function testBarForSmallScreens(): void
    {
        [$client, $user] = $this->setUpConference();
        self::mockTime('2026-08-14 08:00:00 UTC');
        $talk = self::entityManager()->getRepository(Talk::class)->findOneBy(['title' => 'Soldering Workshop']);
        self::assertNotNull($talk);
        self::entityManager()->persist(new TalkMark($user, $talk, MarkLevel::Maybe, new \DateTimeImmutable()));
        self::entityManager()->flush();

        // The tabs choose when, the bar whose talks.
        $crawler = $client->request('GET', self::SCHEDULE.'?day=upcoming');
        self::assertSame(['All days', 'Now', 'Upcoming', 'Fri, 14 Aug', 'Sat, 15 Aug'], $crawler->filter('.time-tabs .nav-link')->each(static fn ($node): string => $node->text()));
        // Without a group, there is no choice for one.
        self::assertSame(['All', 'Mine'], $crawler->filter('.whose-bar a')->each(static fn ($node): string => $node->text()));
        self::assertSelectorTextSame('.whose-bar [aria-current]', 'All');
        self::assertSelectorNotExists('.schedule-filter summary .badge');

        // Each keeps the other's choice, without opening the filter.
        $crawler = $client->click($crawler->filter('.whose-bar')->selectLink('Mine')->link());
        self::assertSelectorTextSame('.time-tabs .active', 'Upcoming');
        self::assertSelectorTextSame('.whose-bar [aria-current]', 'Mine');
        self::assertSelectorNotExists('details.schedule-filter[open]');
        self::assertSelectorTextSame('.schedule-filter summary .badge', 'Mine');
        self::assertSame(['Soldering Workshop'], $crawler->filter('.talk-title a')->each(static fn ($node): string => $node->text()));
        $crawler = $client->click($crawler->filter('.time-tabs')->selectLink('Fri, 14 Aug')->link());
        self::assertSelectorTextSame('.whose-bar [aria-current]', 'Mine');
        self::assertSelectorNotExists('.talk-row');
        $crawler = $client->click($crawler->filter('.time-tabs')->selectLink('All days')->link());
        self::assertSelectorTextSame('.time-tabs .active', 'All days');
        self::assertSelectorTextSame('.day-tabs .active', 'Mine');
        self::assertCount(1, $crawler->filter('.talk-row'));
        $crawler = $client->click($crawler->filter('.whose-bar')->selectLink('All')->link());
        self::assertCount(3, $crawler->filter('.talk-row'));
    }

    public function testFilteringStaysOnTheTab(): void
    {
        self::mockTime('2026-08-01 10:00:00 UTC');
        [$client, $user, $conference] = $this->setUpConference();
        self::entityManager()->persist(new ScheduleSeen($user, $conference, new \DateTimeImmutable('2026-08-01 10:00:00 UTC')));
        self::entityManager()->flush();
        self::mockTime('2026-08-02 10:00:00 UTC');
        ScheduleServer::queueFixture('example.xml', ['5f3c1e2a-7b8d-4c9e-a0f1-000000000102' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202']);
        $conference = self::entityManager()->getRepository(Conference::class)->find($conference->getId());
        self::assertNotNull($conference);
        self::getContainer()->get(ScheduleImporter::class)->import($conference, ImportTrigger::Manual);
        self::mockTime('2026-08-14 08:15:00 UTC');

        foreach (['mark=new' => 'New 1 new talk', 'mark=marked' => 'Mine', 'day=now&hours=28' => 'Now', 'day=upcoming' => 'Upcoming', 'day=2026-08-15' => 'Sat, 15 Aug'] as $query => $tab) {
            $crawler = $client->request('GET', self::SCHEDULE.'?'.$query);
            $count = $crawler->filter('.talk-row')->count();
            self::assertSelectorNotExists('a:contains("Reset filters")');
            // A search that every talk matches.
            $crawler = $client->submit($crawler->selectButton('Filter')->form(), ['q' => 'e']);
            self::assertSelectorTextSame('.day-tabs .nav-link.active', $tab);
            self::assertCount($count, $crawler->filter('.talk-row'), $query);
            $crawler = $client->click($crawler->selectLink('Reset filters')->link());
            self::assertSelectorTextSame('.day-tabs .nav-link.active', $tab);
            self::assertSelectorNotExists('details.schedule-filter[open]');
        }
    }

    public function testViewIsRemembered(): void
    {
        [$client] = $this->setUpConference();
        $client->followRedirects();

        // Choosing a view keeps it out of the URL, with the filters.
        $crawler = $client->click($client->request('GET', self::SCHEDULE.'?q=rails')->selectLink('Timeline')->link());
        self::assertSame('http://localhost'.self::SCHEDULE.'?q=rails', $crawler->getUri());
        self::assertSelectorExists('.timeline-days:not(.is-time-across)');
        $client->click($crawler->filter('a.timeline-axes-toggle')->link());
        self::assertSelectorExists('.timeline-days.is-time-across');

        // It applies wherever the user comes from, also in a new session.
        $client->getCookieJar()->expire('MOCKSESSID');
        $user = self::findUser('ada@example.org');
        self::assertNotNull($user);
        $client->loginUser($user);
        foreach (['', '?mark=marked', '?mark=new', '?day=2026-08-14'] as $query) {
            $client->request('GET', self::SCHEDULE.$query);
            self::assertSelectorTextSame('.view-switch a[aria-current="page"]', 'Timeline', $query);
        }

        // A link that asks for another view changes no choice; its page's links keep it.
        $crawler = $client->request('GET', self::SCHEDULE.'?view=list');
        self::assertSelectorCount(3, '.talk-row');
        // What changes in the dialog is loaded as this page shows it.
        self::assertSame(self::SCHEDULE.'?view=list&axes=time&stages=main', $crawler->filter('#talk-dialog')->attr('data-schedule-url'));
        $client->click($crawler->selectLink('Sat, 15 Aug')->link());
        self::assertSelectorCount(1, '.talk-row');
        $client->request('GET', self::SCHEDULE);
        self::assertSelectorExists('.timeline-days.is-time-across');

        // Back to the list, and to the timeline as it was.
        $crawler = $client->click($client->getCrawler()->selectLink('List')->link());
        self::assertSelectorCount(3, '.talk-row');
        $client->click($crawler->selectLink('Timeline')->link());
        self::assertSelectorExists('.timeline-days.is-time-across');

        // Invalid values are ignored, and the redirect stays on this conference.
        $client->request('GET', self::SCHEDULE.'?view=grid&remember=view');
        self::assertSelectorExists('.timeline-days');
        $crawler = $client->request('GET', self::SCHEDULE.'?view=list&remember=view&slug=other');
        self::assertSame('http://localhost'.self::SCHEDULE, $crawler->getUri());
    }

    public function testScheduleOpensOnAllDaysDuringTheConference(): void
    {
        [$client] = $this->setUpConference();
        self::mockTime('2026-08-15 12:15:00 UTC');

        $crawler = $this->assertTitles($client, [], ['Opening Ceremony', 'Mapping the Rails', 'Soldering Workshop']);
        self::assertSelectorTextSame('.day-tabs .nav-link.active', 'All');
        self::assertSelectorNotExists('#filter-day option[selected]');
        // The button leads to the current time.
        self::assertSame('#now', $crawler->filter('.now-jump:not([hidden])')->attr('href'));
        // Links, e.g. from a notification, show what they say, not only today's talks.
        $this->assertTitles($client, ['q' => 'carol'], ['Mapping the Rails', 'Soldering Workshop']);

        // A chosen day stays when the filters are reset.
        $this->assertTitles($client, ['day' => '2026-08-15', 'q' => 'carol'], ['Soldering Workshop']);
        self::assertSelectorExists('details.schedule-filter[open]');
        self::assertSame(self::SCHEDULE.'?day=2026-08-15', $client->getCrawler()->selectLink('Reset filters')->attr('href'));
    }

    public function testFirstVisitIsRemembered(): void
    {
        [$client, $user, $conference] = $this->setUpConference();
        self::mockTime('2026-08-01 10:00:00 UTC');

        $client->request('GET', self::SCHEDULE);
        $client->request('GET', self::SCHEDULE.'?day=all');
        $seen = self::entityManager()->getRepository(ScheduleSeen::class)->findBy(['user' => $user->getId(), 'conference' => $conference->getId()]);
        self::assertCount(1, $seen);
        // The first visit, not the last.
        self::assertSame('2026-08-01 10:00', $seen[0]->getSeenAt()->format('Y-m-d H:i'));
    }

    public function testNewTalks(): void
    {
        self::mockTime('2026-08-01 10:00:00 UTC');
        [$client, $user, $conference] = $this->setUpConference();
        $crawler = $client->request('GET', self::SCHEDULE.'?day=all');
        // Nothing is new on the first visit.
        self::assertSame(['All', 'Mine', 'Now', 'Upcoming', 'Fri, 14 Aug', 'Sat, 15 Aug'], $crawler->filter('.day-tabs .nav-link')->each(static fn ($node): string => $node->text()));

        // An import a day later replaces a talk with a new one, in a new room.
        self::mockTime('2026-08-02 10:00:00 UTC');
        ScheduleServer::queueFixture('example.xml', ['5f3c1e2a-7b8d-4c9e-a0f1-000000000102' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202', 'Hall B' => 'Hall C']);
        $conference = self::entityManager()->getRepository(Conference::class)->find($conference->getId());
        self::assertNotNull($conference);
        self::getContainer()->get(ScheduleImporter::class)->import($conference, ImportTrigger::Manual);

        $crawler = $client->request('GET', self::SCHEDULE.'?day=all');
        self::assertSame(['All', 'Mine', 'New 1 new talk', 'Now', 'Upcoming', 'Fri, 14 Aug', 'Sat, 15 Aug'], $crawler->filter('.day-tabs .nav-link')->each(static fn ($node): string => trim(preg_replace('/\s+/u', ' ', $node->text()) ?? '')));
        self::assertSame(['Mapping the Rails'], $crawler->filter('.talk-row:has(.badge:contains("New")) .talk-title a')->each(static fn ($node): string => $node->text()));

        $crawler = $client->click($crawler->filter('.day-tabs .nav-link')->eq(2)->link());
        self::assertSelectorExists('.day-tabs .nav-link.active[href$="mark=new"]');
        self::assertSame(['Mapping the Rails'], $crawler->filter('.talk-title a')->each(static fn ($node): string => $node->text()));
        self::assertSelectorTextContains('main', 'Talks added since Aug 1, 2026');
        self::assertSelectorTextContains('main', 'New room: Hall C.');

        // The button is above the list and again at its end, in every view.
        self::assertSelectorCount(1, 'form[action$="/seen"]:has(~ section .talk-row)');
        self::assertSelectorCount(1, 'section:has(.talk-row) ~ form[action$="/seen"]');
        foreach (['timeline', 'fahrplan'] as $view) {
            $client->request('GET', self::SCHEDULE.'?mark=new&view='.$view);
            self::assertSelectorCount(2, 'form[action$="/seen"]');
        }
        // Not twice in a row when a filter leaves no talks between them.
        $client->request('GET', self::SCHEDULE.'?mark=new&q=nothing');
        self::assertSelectorNotExists('.talk-row');
        self::assertSelectorCount(1, 'form[action$="/seen"]');

        // Reviewed: nothing is new any more.
        $client->submit($crawler->selectButton('Mark all as seen')->form());
        self::assertResponseRedirects(self::SCHEDULE);
        $crawler = $client->request('GET', self::SCHEDULE.'?day=all');
        self::assertSame(0, $crawler->filter('.day-tabs .nav-link:contains("New")')->count());
        $client->request('GET', self::SCHEDULE.'?mark=new');
        self::assertSelectorTextContains('main', 'No new talks since then.');
        self::assertSelectorNotExists('form[action$="/seen"]');
        self::assertSelectorNotExists('.talk-row');

        // The form needs its token.
        $client->request('POST', self::SCHEDULE.'/seen');
        self::assertResponseStatusCodeSame(403);
    }

    public function testFetchInfoBelowEachView(): void
    {
        self::mockTime('2026-08-01 10:00:00 UTC');
        [$client, , $conference] = $this->setUpConference();
        $info = static fn (string $query): string => preg_replace('/\s+/u', ' ', $client->request('GET', self::SCHEDULE.$query)->filter('main .schedule-fetch-info')->text()) ?? '';

        self::mockTime('2026-08-01 10:30:00 UTC');
        foreach (['', '?view=timeline', '?view=fahrplan', '?day=now&view=fahrplan', '?day=now', '?mark=marked', '?mark=new'] as $query) {
            self::assertSame('Schedule data fetched at Aug 1, 2026, 12:00 PM, next refresh at Aug 1, 2026, 1:00 PM, every hour. Schedule version: 1.0 Alpaca', $info($query), $query);
        }

        self::assertSame(['Schedule data fetched at', 'next refresh at', 'Schedule version:'], $client->getCrawler()->filter('.schedule-fetch-info strong')->each(static fn ($node): string => $node->text()));

        // The worker has not come to it yet.
        self::mockTime('2026-08-01 11:01:00 UTC');
        self::assertStringContainsString('12:00 PM, next refresh in a few minutes, every hour.', $info(''));

        // A failed attempt moves the next fetch, not the last one.
        $conference = self::entityManager()->getRepository(Conference::class)->find($conference->getId());
        self::assertNotNull($conference);
        $conference->recordImportAttempt(new \DateTimeImmutable('2026-08-01 11:01:00 UTC'));
        self::entityManager()->flush();
        self::assertStringContainsString('fetched at Aug 1, 2026, 12:00 PM, next refresh at Aug 1, 2026, 2:01 PM, every hour.', $info(''));

        $conference = self::entityManager()->getRepository(Conference::class)->find($conference->getId());
        self::assertNotNull($conference);
        $conference->setRefreshInterval(360);
        self::entityManager()->flush();
        self::assertStringContainsString('next refresh at Aug 1, 2026, 7:01 PM, every 6 hours.', $info(''));

        $conference = self::entityManager()->getRepository(Conference::class)->find($conference->getId());
        self::assertNotNull($conference);
        $conference->setRefreshInterval(null);
        self::entityManager()->flush();
        self::assertStringContainsString('fetched at Aug 1, 2026, 12:00 PM, no automatic updates.', $info(''));
    }

    public function testNowTab(): void
    {
        [$client] = $this->setUpConference();
        // 10:15 in the conference's time zone (UTC+2): the opening runs until 10:30, the next talk starts at 11:00.
        self::mockTime('2026-08-14 08:15:00 UTC');

        $crawler = $client->request('GET', self::SCHEDULE.'?q=a');
        $tabs = $crawler->filter('.day-tabs .nav-link');
        self::assertSame(['All', 'Mine', 'Now', 'Upcoming', 'Fri, 14 Aug', 'Sat, 15 Aug'], $tabs->each(static fn ($node): string => $node->text()));
        // Like a day tab, it keeps the other filters.
        self::assertSame(self::SCHEDULE.'?day=now&q=a', $tabs->eq(2)->attr('href'));

        // Running and starting within the hour; the tab alone doesn't open the filter.
        $crawler = $this->assertTitles($client, ['day' => 'now'], ['Opening Ceremony', 'Mapping the Rails']);
        self::assertSelectorTextSame('.day-tabs .nav-link.active[aria-current="page"]', 'Now');
        self::assertSelectorNotExists('details.schedule-filter[open]');
        self::assertSame('now', $crawler->filter('#filter-day option[selected]')->attr('value'));
        // A line between the running talk and the next one.
        self::assertSame('Mapping the Rails', $crawler->filter('.now-marker:not([hidden]) + .talk-row .talk-title')->text());
        self::assertSame('10:15', $crawler->filter('.now-marker:not([hidden])')->text());
        // The first day heading shows the time of the request.
        self::assertSame('Friday, August 14, 2026 · 10:15', $crawler->filter('.day-heading')->first()->text());
        $client->request('GET', self::SCHEDULE.'?day=now&view=timeline');
        self::assertSelectorTextSame('.day-heading', 'Friday, August 14, 2026 · 10:15');
        // A line at the current time, labelled in the hours column.
        self::assertSelectorTextSame('#timeline-1 > .timeline-now-label:not([hidden])', '10:15');

        // Today's tab has the line too, the other days don't.
        $today = $client->request('GET', self::SCHEDULE.'?day=2026-08-14');
        self::assertSame('Mapping the Rails', $today->filter('.now-marker:not([hidden]) + .talk-row .talk-title')->text());
        $client->request('GET', self::SCHEDULE.'?day=2026-08-14&view=timeline');
        self::assertSelectorTextSame('#timeline-1 > .timeline-now-label:not([hidden])', '10:15');
        $client->request('GET', self::SCHEDULE.'?day=2026-08-15');
        self::assertSelectorNotExists('.now-marker:not([hidden])');
        $client->request('GET', self::SCHEDULE.'?day=2026-08-15&view=timeline');
        self::assertSelectorNotExists('.timeline-now:not([hidden])');

        // With all days, today has the line too, whichever day that is.
        $all = $client->request('GET', self::SCHEDULE.'?day=all');
        self::assertSame('Mapping the Rails', $all->filter('.now-marker:not([hidden]) + .talk-row .talk-title')->text());
        $client->request('GET', self::SCHEDULE.'?day=all&view=timeline');
        self::assertSelectorTextSame('#timeline-1 > .timeline-now-label:not([hidden])', '10:15');
        self::assertSelectorCount(1, '.timeline > .timeline-now:not([hidden])');
        self::mockTime('2026-08-15 12:15:00 UTC');
        $client->request('GET', self::SCHEDULE.'?day=all&view=timeline');
        self::assertSelectorTextSame('#timeline-2 > .timeline-now-label:not([hidden])', '14:15');
        self::assertSelectorCount(1, '.timeline > .timeline-now:not([hidden])');
        // The button jumps to it.
        self::assertSame('#now', $client->getCrawler()->filter('.now-jump:not([hidden])')->attr('href'));
        self::assertSelectorExists('#timeline-2 > #now');
        // After the day's last talk started, the line is below it.
        self::mockTime('2026-08-14 09:30:00 UTC');
        $all = $client->request('GET', self::SCHEDULE.'?day=all');
        self::assertSame('Mapping the Rails', $all->filter('.schedule-list > #now:last-child')->previousAll()->first()->filter('.talk-title')->text());
        self::assertSelectorExists('.now-jump:not([hidden])');
        // Not at night, between the days.
        self::mockTime('2026-08-15 01:00:00 UTC');
        $client->request('GET', self::SCHEDULE.'?day=all');
        self::assertSelectorNotExists('.now-jump:not([hidden])');
        self::assertSelectorNotExists('.now-marker:not([hidden])');
        $client->request('GET', self::SCHEDULE.'?day=all&view=timeline');
        self::assertSelectorNotExists('.timeline-now:not([hidden])');
        self::mockTime('2026-08-14 08:15:00 UTC');
        $crawler = $client->request('GET', self::SCHEDULE.'?day=now');

        // Load more reaches the next talk, the next day at 14:00, back at the last talk shown.
        $more = (string) $crawler->selectLink('Load more…')->attr('href');
        $last = $crawler->filter('.talk-row')->last()->attr('id');
        self::assertSame(self::SCHEDULE.'?day=now&hours=28#'.$last, $more);
        $crawler = $this->assertTitles($client, ['day' => 'now', 'hours' => '28'], ['Opening Ceremony', 'Mapping the Rails', 'Soldering Workshop']);
        self::assertSelectorNotExists('a:contains("Load more")');
        // Other tabs drop the hours.
        self::assertSame(self::SCHEDULE.'?day=2026-08-15', $crawler->filter('.day-tabs .nav-link')->last()->attr('href'));

        // Between talks: nothing now, Load more still reaches the next one.
        self::mockTime('2026-08-14 12:30:00 UTC');
        $crawler = $this->assertTitles($client, ['day' => 'now'], []);
        self::assertSelectorTextContains('main', 'No talks are running right now or starting soon.');
        self::assertSame(self::SCHEDULE.'?day=now&hours=24', $crawler->selectLink('Load more…')->attr('href'));

        // Before and after the conference, the tab says when it starts or ended.
        self::mockTime('2026-08-14 06:30:00 UTC');
        $this->assertTitles($client, ['day' => 'now'], []);
        self::assertSelectorTextContains('main', 'The first talk starts in 1 hour.');
        self::mockTime('2026-07-14 06:30:00 UTC');
        $this->assertTitles($client, ['day' => 'now'], []);
        self::assertSelectorTextContains('main', 'The first talk starts in 31 days.');
        // More than a week ahead, Load more wouldn't reach it.
        self::assertSelectorNotExists('a:contains("Load more")');
        self::mockTime('2026-08-15 13:30:45 UTC');
        $this->assertTitles($client, ['day' => 'now'], []);
        self::assertSelectorTextContains('main', 'The conference ended 45 seconds ago.');
        self::mockTime('2026-08-18 13:30:00 UTC');
        $crawler = $this->assertTitles($client, ['day' => 'now'], []);
        self::assertSelectorTextContains('main', 'The conference ended 3 days ago.');
        self::assertSame(['All', 'Mine', 'Now', 'Upcoming', 'Fri, 14 Aug', 'Sat, 15 Aug'], $crawler->filter('.day-tabs .nav-link')->each(static fn ($node): string => $node->text()));
    }

    public function testMarkTalkWithoutJavaScript(): void
    {
        [$client] = $this->setUpConference();

        $crawler = $client->request('GET', self::SCHEDULE.'?q=opening');
        $row = $crawler->filter('.talk-row');
        $client->submit($row->filter('button[value="attending"]')->form());
        // Back at the talk's row, not at the top of the page.
        self::assertResponseRedirects(self::SCHEDULE.'?q=opening#'.$row->attr('id'));

        $crawler = $client->followRedirect();
        self::assertSelectorExists('.talk-row .mark-form[data-mark="attending"]');
        self::assertSame('true', $crawler->filter('.talk-row button[title="Attending"]')->attr('aria-pressed'));

        $this->assertTitles($client, ['mark' => 'attending'], ['Opening Ceremony']);
        $this->assertTitles($client, ['mark' => 'marked'], ['Opening Ceremony']);
        $this->assertTitles($client, ['mark' => 'unmarked'], ['Mapping the Rails', 'Soldering Workshop']);

        // Clicking the active level removes the mark.
        $crawler = $client->request('GET', self::SCHEDULE.'?q=opening');
        $client->submit($crawler->filter('.talk-row button[title="Attending"]')->form());
        $client->followRedirect();
        self::assertSelectorExists('.talk-row .mark-form[data-mark="none"]');
    }

    public function testChangeMarkWithHtmx(): void
    {
        [$client] = $this->setUpConference();
        $crawler = $client->request('GET', self::OPENING);
        $form = $crawler->filter('.mark-form button[value="maybe"]')->form();

        $client->request('POST', $form->getUri(), $form->getPhpValues(), server: ['HTTP_HX_REQUEST' => 'true']);

        self::assertResponseIsSuccessful();
        $fragment = (string) $client->getResponse()->getContent();
        self::assertStringStartsWith('<form class="mark-form"', trim($fragment));
        self::assertStringNotContainsString('<html', $fragment);
        self::assertMatchesRegularExpression('/value="none"[^>]*aria-pressed="true"[^>]*title="Maybe"/s', $fragment);
        // The row of the schedule takes its color from this.
        self::assertStringContainsString('data-mark="maybe"', $fragment);
    }

    public function testWatchTalkWithoutJavaScript(): void
    {
        [$client] = $this->setUpConference();

        // Only the talk page and the dialog have the watch buttons, not the list.
        $crawler = $client->request('GET', self::SCHEDULE.'?q=opening');
        self::assertCount(0, $crawler->filter('.talk-row .watch-form'));

        $crawler = $client->request('GET', self::OPENING);
        $client->submit($crawler->filter('.watch-form button[name="venue"]')->form());
        self::assertResponseRedirects(self::OPENING);

        $crawler = $client->followRedirect();
        self::assertSame('true', $crawler->filter('.watch-form button[name="venue"]')->attr('aria-pressed'));
        self::assertSame('false', $crawler->filter('.watch-form button[name="recording"]')->attr('aria-pressed'));
        // Watching is separate from the marks.
        self::assertSelectorExists('.mark-form[data-mark="none"]');

        $this->assertTitles($client, ['mark' => 'watched'], ['Opening Ceremony']);
        $this->assertTitles($client, ['mark' => 'unwatched'], ['Mapping the Rails', 'Soldering Workshop']);

        // Both kinds are independent toggles.
        $crawler = $client->request('GET', self::OPENING);
        $client->submit($crawler->filter('.watch-form button[name="recording"]')->form());
        $crawler = $client->followRedirect();
        $client->submit($crawler->filter('.watch-form button[name="venue"]')->form());
        $crawler = $client->followRedirect();
        self::assertSame('false', $crawler->filter('.watch-form button[name="venue"]')->attr('aria-pressed'));
        self::assertSame('true', $crawler->filter('.watch-form button[name="recording"]')->attr('aria-pressed'));
        $this->assertTitles($client, ['mark' => 'watched'], ['Opening Ceremony']);

        // Clearing the last kind removes the record.
        $crawler = $client->request('GET', self::OPENING);
        $client->submit($crawler->filter('.watch-form button[name="recording"]')->form());
        $this->assertTitles($client, ['mark' => 'watched'], []);
        self::assertSame(0, self::entityManager()->getRepository(TalkWatch::class)->count());
    }

    public function testWatchWithHtmx(): void
    {
        [$client] = $this->setUpConference();
        $crawler = $client->request('GET', self::OPENING);
        $form = $crawler->filter('.watch-form button[name="recording"]')->form();

        $client->request('POST', $form->getUri(), $form->getPhpValues(), server: ['HTTP_HX_REQUEST' => 'true']);

        self::assertResponseIsSuccessful();
        $fragment = (string) $client->getResponse()->getContent();
        self::assertStringStartsWith('<form class="watch-form"', trim($fragment));
        self::assertStringContainsString('data-watched="true"', $fragment);
        self::assertMatchesRegularExpression('/name="recording" value="0"[^>]*aria-pressed="true"/s', $fragment);
        self::assertMatchesRegularExpression('/name="venue" value="1"[^>]*aria-pressed="false"/s', $fragment);
    }

    public function testWatchingIsPrivate(): void
    {
        [$client] = $this->setUpConference();
        $crawler = $client->request('GET', self::OPENING);
        $client->submit($crawler->filter('.watch-form button[name="venue"]')->form());

        $client->loginUser(self::createUser('grace@example.org', 'Grace'));
        $crawler = $client->request('GET', self::OPENING);
        self::assertSame('false', $crawler->filter('.watch-form button[name="venue"]')->attr('aria-pressed'));
        $this->assertTitles($client, ['mark' => 'watched'], []);

        $client->request('POST', (string) $crawler->filter('.watch-form')->attr('action'), ['_token' => 'invalid', 'venue' => '1']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testRoomLinksToTheC3navMap(): void
    {
        [$client] = $this->setUpConference();
        $client->request('GET', self::OPENING);
        self::assertSelectorTextNotContains('.conference-facts', 'Show on map');

        $conference = self::entityManager()->getRepository(Conference::class)->findOneBy(['slug' => 'excamp26']);
        self::assertNotNull($conference);
        $conference->setC3navUrl('https://map.example.org/');
        self::entityManager()->flush();
        $link = $client->request('GET', self::OPENING)->selectLink('Show on map');
        self::assertSame('https://map.example.org/l/8b7c6f30-0d4c-4e57-a1b4-2f0e9a1c0a01/', $link->attr('href'));

        // In the dialog, too.
        $client->request('GET', self::OPENING, server: ['HTTP_HX_REQUEST' => 'true']);
        self::assertStringContainsString('Show on map', (string) $client->getResponse()->getContent());

        // Not for a room whose guid the schedule does not say.
        self::entityManager()->getConnection()->executeStatement('UPDATE room SET guid = NULL');
        self::entityManager()->clear();
        $client->request('GET', self::OPENING);
        self::assertSelectorTextNotContains('.conference-facts', 'Show on map');
    }

    public function testNoRecordingDisablesWatchLaterAndRecording(): void
    {
        [$client, $user] = $this->setUpConference();
        $crawler = $client->request('GET', self::SCHEDULE.'?q=soldering');
        $row = $crawler->filter('.talk-row');
        self::assertNotNull($row->filter('button[value="watch_later"]')->attr('disabled'));
        self::assertSame('Watch later (Will not be recorded)', $row->filter('button[value="watch_later"]')->attr('title'));
        self::assertCount(1, $row->filter('button[value="watch_later"] svg.lucide-video-off'));
        self::assertNull($row->filter('button[value="attending"]')->attr('disabled'));
        $crawler = $client->request('GET', self::SOLDERING);
        self::assertNotNull($crawler->filter('.watch-form button[name="recording"]')->attr('disabled'));
        self::assertCount(1, $crawler->filter('.watch-form button[name="recording"] svg.lucide-monitor-x'));
        self::assertNull($crawler->filter('.watch-form button[name="venue"]')->attr('disabled'));
        // The talk page and dialog say so; other schedules may not tell.
        // The workshop is on 15 August, 12:00–13:30 UTC.
        self::mockTime('2026-08-15 11:59:00 UTC');
        $client->request('GET', self::SOLDERING, server: ['HTTP_HX_REQUEST' => 'true']);
        self::assertStringContainsString('<dt>Recording</dt>', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('<dd>Will not be recorded</dd>', (string) $client->getResponse()->getContent());
        self::mockTime('2026-08-15 12:00:00 UTC');
        $client->request('GET', self::SOLDERING);
        self::assertSelectorTextContains('.conference-facts', 'Recording Is not being recorded');
        self::mockTime('2026-08-15 13:30:00 UTC');
        $client->request('GET', self::SOLDERING);
        self::assertSelectorTextContains('.conference-facts', 'Recording Was not recorded');
        $client->request('GET', '/conferences/excamp26/talks/5f3c1e2a-7b8d-4c9e-a0f1-000000000102');
        self::assertSelectorTextContains('.conference-facts', 'Recording Not stated in the schedule');
        // The opening (14 August, 08:00–08:30 UTC) will be recorded.
        $client->request('GET', self::OPENING);
        self::assertSelectorTextContains('.conference-facts', 'Recording Was recorded');
        self::mockTime('2026-08-14 08:10:00 UTC');
        $client->request('GET', self::OPENING);
        self::assertSelectorTextContains('.conference-facts', 'Recording Is being recorded');
        self::mockTime('2026-08-13 08:00:00 UTC');
        $client->request('GET', self::OPENING);
        self::assertSelectorTextContains('.conference-facts', 'Recording Will be recorded');
        // Other talks keep them.
        $crawler = $client->request('GET', self::OPENING);
        self::assertNull($crawler->filter('.mark-form button[value="watch_later"]')->attr('disabled'));
        self::assertNull($crawler->filter('.watch-form button[name="recording"]')->attr('disabled'));

        // Set before the schedule said so, they can still be undone.
        $talk = self::entityManager()->getRepository(Talk::class)->findOneBy(['title' => 'Soldering Workshop']);
        $user = self::entityManager()->getRepository(User::class)->find($user->getId());
        self::assertNotNull($talk);
        self::assertNotNull($user);
        self::entityManager()->persist(new TalkMark($user, $talk, MarkLevel::WatchLater, new \DateTimeImmutable()));
        $watch = new TalkWatch($user, $talk);
        $watch->setWatched(WatchKind::Recording, true, new \DateTimeImmutable());
        self::entityManager()->persist($watch);
        self::entityManager()->flush();
        $crawler = $client->request('GET', self::SCHEDULE.'?q=soldering');
        self::assertNull($crawler->filter('.talk-row button[value="none"]')->attr('disabled'));
        $crawler = $client->request('GET', self::SOLDERING);
        self::assertNull($crawler->filter('.watch-form button[name="recording"]')->attr('disabled'));
    }

    public function testTalkDialog(): void
    {
        [$client] = $this->setUpConference();

        // The schedule links talks for the dialog, in the list and the timeline.
        $crawler = $client->request('GET', self::SCHEDULE);
        self::assertSelectorExists('dialog#talk-dialog.dialog[aria-labelledby="talk-dialog-title"]');
        self::assertSame(self::OPENING, $crawler->filter('.talk-row a[data-talk-dialog]')->first()->attr('href'));
        // Ids stay unique next to the full forms in the dialog.
        self::assertSelectorExists('.talk-row button[id$="-attending-compact"]');
        $client->request('GET', self::SCHEDULE.'?view=timeline');
        self::assertSelectorExists('.timeline-item a.stretched-link[data-talk-dialog][href="'.self::OPENING.'"]');

        // Requested by htmx, the talk page is only the dialog's content.
        $client->request('GET', self::OPENING, server: ['HTTP_HX_REQUEST' => 'true']);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Vary', 'HX-Request');
        $fragment = (string) $client->getResponse()->getContent();
        self::assertStringStartsWith('<div class="dialog-header">', trim($fragment));
        self::assertStringNotContainsString('<html', $fragment);
        $dialog = new Crawler($fragment, 'http://localhost'.self::OPENING);
        self::assertSame('Opening Ceremony', $dialog->filter('#talk-dialog-title')->text());
        self::assertSame(self::OPENING, $dialog->selectLink('Open talk page')->attr('href'));
        self::assertCount(1, $dialog->filter('.dialog-footer button[data-bs-dismiss="dialog"]'));
        // Below the dialog's title (h2), its sections have h3 headings.
        self::assertCount(0, $dialog->filter('.dialog-body h2'));
        self::assertSame('Your mark', $dialog->filter('#dialog-mark-heading')->text());
        self::assertCount(1, $dialog->filter('.mark-form button#mark-'.$dialog->filter('[data-talk-id]')->attr('data-talk-id').'-attending'));
        self::assertCount(1, $dialog->filter('.watch-form'));
        self::assertCount(1, $dialog->filter('.conference-facts a[href="https://schedule.example.org/talk/101"]'));
        self::assertStringContainsString('Welcome to Example Camp.', $dialog->filter('[aria-labelledby="dialog-abstract-heading"]')->text());
        self::assertStringContainsString('What to expect in the next two days.', $dialog->filter('[aria-labelledby="dialog-description-heading"]')->text());
        // Notes and tags stay on the talk page.
        self::assertCount(0, $dialog->filter('#comments, #tags'));

        // Without htmx, the whole page; caches keep both apart.
        $client->request('GET', self::OPENING);
        self::assertResponseHeaderSame('Vary', 'HX-Request');
        self::assertSelectorExists('#comments');
    }

    public function testOverlapsWithMarkedTalks(): void
    {
        [$client, $user, $conference] = $this->setUpConference();
        $hallB = self::entityManager()->getRepository(Room::class)->findOneBy(['name' => 'Hall B']);
        self::assertNotNull($hallB);

        // The opening is from 10:00 to 10:30. Next to it is not an overlap, and only the user's own marks count.
        $this->addTalk($conference, 'Ends before', '09:30', 30, $hallB, $user);
        $this->addTalk($conference, 'Starts after', '10:30', 30, $hallB, $user);
        $this->addTalk($conference, 'Not marked', '10:00', 30, $hallB);
        $this->addTalk($conference, 'Marked by others', '10:00', 30, $hallB, self::createUser('bob@example.org', 'Bob'));
        $this->addTalk($conference, 'Cancelled', '10:00', 30, $hallB, $user)->cancel(new \DateTimeImmutable());
        self::entityManager()->flush();
        $client->request('GET', self::OPENING);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#overlaps');

        $this->addTalk($conference, 'All morning', '08:00', 240, null, $user, MarkLevel::WatchLater);
        $client->request('GET', self::OPENING);
        self::assertSelectorTextContains('#overlaps-heading', 'This talk overlaps with another talk you marked');
        $this->addTalk($conference, 'Late overlap', '10:20', 40, $hallB, $user, MarkLevel::Attending);

        $crawler = $client->request('GET', self::OPENING);
        self::assertSelectorExists('#overlaps.card.theme-info');
        self::assertSelectorTextSame('h2#overlaps-heading', 'This talk overlaps with 2 other talks you marked');
        self::assertSame(['All morning', 'Late overlap'], $crawler->filter('.overlap-timeline a')->each(static fn (Crawler $node): string => $node->text()));
        self::assertSame(['Watch later', 'Attending'], $crawler->filter('#overlaps .overlap-mark')->each(static fn (Crawler $node): string => $node->text()));
        $rows = $crawler->filter('#overlaps li');
        self::assertSame('This talk 10:00–10:30 · Hall A', $rows->eq(0)->text());
        self::assertStringContainsString('08:00–12:00 · 30 min overlap', $rows->eq(1)->text());
        self::assertStringContainsString('10:20–11:00 · 10 min overlap · Hall B', $rows->eq(2)->text());
        // The time axis is from 9:30 to 11:00, not the whole morning.
        self::assertSame(['09:30', '10:00', '10:30'], $crawler->filter('.overlap-axis text')->each(static fn (Crawler $node): string => $node->text()));
        $bars = $rows->eq(2)->filter('.overlap-bar rect');
        self::assertSame(['55.556%', '44.444%'], [$bars->eq(0)->attr('x'), $bars->eq(0)->attr('width')]);
        self::assertSame(['55.556%', '11.111%'], [$bars->eq(1)->attr('x'), $bars->eq(1)->attr('width')]);
        self::assertSame('100%', $rows->eq(1)->filter('.overlap-bar-rest')->attr('width'));

        // All talks at the time are in the schedule, whatever the stages.
        $client->click($crawler->selectLink('All talks at this time')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.timeline-item .timeline-title', 'All morning');
        self::assertSelectorExists('#'.parse_url((string) $crawler->selectLink('All talks at this time')->attr('href'), \PHP_URL_FRAGMENT));
        self::assertSelectorTextContains('.timeline', 'Not marked');

        // The dialog has them too, and their links open in it.
        $client->request('GET', self::OPENING, server: ['HTTP_HX_REQUEST' => 'true']);
        $dialog = new Crawler((string) $client->getResponse()->getContent());
        self::assertCount(1, $dialog->filter('h3#overlaps-heading'));
        self::assertCount(2, $dialog->filter('#overlaps a[data-talk-dialog]'));
        self::assertCount(0, $dialog->filter('#overlaps .card-footer'));
    }

    public function testMarkRequiresCsrfToken(): void
    {
        [$client] = $this->setUpConference();
        $crawler = $client->request('GET', self::OPENING);
        $action = (string) $crawler->filter('.mark-form')->attr('action');

        $client->request('POST', $action, ['_token' => 'invalid', 'level' => 'maybe']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testReturnPathMustBeLocal(): void
    {
        [$client] = $this->setUpConference();
        $crawler = $client->request('GET', self::SCHEDULE);
        $form = $crawler->filter('.talk-row button[value="maybe"]')->first()->form();
        $client->submit($form, ['return_to' => '//evil.example/']);
        self::assertResponseRedirects(self::OPENING);
    }

    public function testTalkPage(): void
    {
        [$client, , $conference] = $this->setUpConference();

        $client->request('GET', self::OPENING);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Opening Ceremony');
        self::assertSelectorTextContains('.conference-facts', 'Friday, August 14, 2026, 10:00–10:30');
        self::assertSelectorTextContains('.conference-facts', '30 minutes');
        self::assertSelectorTextContains('.conference-facts', 'Recording Was recorded');
        // Room, track and language lead to the schedule, filtered on all days.
        $facts = $client->getCrawler()->filter('.conference-facts');
        $hallA = self::entityManager()->getRepository(Room::class)->findOneBy(['name' => 'Hall A']);
        self::assertNotNull($hallA);
        self::assertSame(self::SCHEDULE.'?room='.$hallA->getId()->toRfc4122(), $facts->selectLink('Hall A')->attr('href'));
        self::assertSame(self::SCHEDULE.'?track=Community', $facts->selectLink('Community')->attr('href'));
        self::assertSame(self::SCHEDULE.'?language=en', $facts->selectLink('EN')->attr('href'));
        self::assertSelectorTextContains('main', 'Welcome to Example Camp.');
        // A rule separates the talk from the notes.
        self::assertSelectorExists('hr + #comments');
        // The conference's own page for the talk comes first.
        self::assertSelectorTextSame('.conference-facts dt:first-child', 'Schedule');
        self::assertSelectorTextSame('.conference-facts dd:nth-child(2) a[href="https://schedule.example.org/talk/101"]', 'View in the conference schedule');

        // The first import records no changes; later ones list theirs.
        self::assertSelectorNotExists('#changes');
        ScheduleServer::queueFixture('example.xml', ['<title>Opening Ceremony</title>' => '<title>Opening</title>']);
        $conference = self::entityManager()->getRepository(Conference::class)->find($conference->getId());
        self::assertNotNull($conference);
        self::getContainer()->get(ScheduleImporter::class)->import($conference, ImportTrigger::Manual);
        $crawler = $client->request('GET', self::OPENING);
        self::assertSelectorTextSame('#changes summary', '1 change from schedule imports');
        self::assertSelectorTextSame('#changes tbody td:nth-child(2)', 'updated');
        self::assertSelectorTextSame('#changes tbody tr:first-child td:nth-child(3)', 'title');
        self::assertStringContainsString('"new": "Opening"', $crawler->filter('#changes tbody tr:first-child pre')->text());

        $client->request('GET', '/conferences/excamp26/talks/5f3c1e2a-7b8d-4c9e-a0f1-999999999999');
        self::assertResponseStatusCodeSame(404);
        // The track link's filter (the opening was renamed by the import above).
        $this->assertTitles($client, ['day' => 'all', 'track' => 'Community'], ['Opening']);
    }

    public function testTags(): void
    {
        [$client] = $this->setUpConference();

        // Without tags, the tag filter is there, but disabled, and says why.
        $client->request('GET', self::SCHEDULE);
        self::assertSelectorExists('#filter-tag[disabled][aria-describedby="filter-tag-help"]');
        self::assertSelectorTextContains('#filter-tag-help', 'Tag talks on their pages');
        self::assertSelectorNotExists('#filter-track[disabled]');

        $client->request('GET', self::OPENING);
        $client->submitForm('Add tag', ['label' => '  must   see ']);
        self::assertResponseRedirects(self::OPENING.'#tags');

        $client->followRedirect();
        self::assertSelectorTextContains('#talk-tags .badge', 'must see');

        // Adding the same tag twice keeps one.
        $client->submitForm('Add tag', ['label' => 'must see']);
        $crawler = $client->followRedirect();
        self::assertCount(1, $crawler->filter('#talk-tags .badge'));

        $this->assertTitles($client, ['tag' => 'must see'], ['Opening Ceremony']);
        self::assertSelectorExists('#filter-tag option[value="must see"]');
        self::assertSelectorNotExists('#filter-tag[disabled]');

        $client->request('GET', self::OPENING);
        $client->submitForm('Remove tag "must see"');
        $client->followRedirect();
        self::assertSelectorNotExists('#talk-tags .badge');
    }

    public function testTagsWithHtmx(): void
    {
        [$client] = $this->setUpConference();
        $crawler = $client->request('GET', self::OPENING);
        $form = $crawler->selectButton('Add tag')->form(['label' => 'hardware']);

        $client->request('POST', $form->getUri(), $form->getPhpValues(), server: ['HTTP_HX_REQUEST' => 'true']);

        $fragment = (string) $client->getResponse()->getContent();
        self::assertStringStartsWith('<div id="talk-tags"', trim($fragment));
        self::assertStringContainsString('hardware', $fragment);
    }

    public function testComments(): void
    {
        [$client] = $this->setUpConference();

        $client->request('GET', self::OPENING);
        $client->submitForm('Add note', ['talk_comment[body]' => "Sit in the **front**.\n\nBring <earplugs>."]);
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Your note has been added.');
        self::assertSelectorTextContains('#comments .card', 'Sit in the front.');
        // Markdown is rendered, HTML is escaped.
        self::assertSelectorTextSame('#comments .card .markdown strong', 'front');
        self::assertStringContainsString('Bring &lt;earplugs&gt;.', (string) $client->getResponse()->getContent());

        $client->click($crawler->filter('#comments .card')->selectLink('Edit')->link());
        $client->submitForm('Save note', ['talk_comment[body]' => 'Sit in the back.']);
        $client->followRedirect();
        self::assertSelectorTextContains('#comments .card', 'Sit in the back.');
        self::assertSelectorTextContains('#comments .card', 'edited');

        $crawler = $client->request('GET', self::SCHEDULE);
        self::assertStringContainsString('1', $crawler->filter('.talk-row')->first()->filter('[title="1 note"]')->text());

        $client->request('GET', self::OPENING);
        $client->submitForm('Delete');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Your note has been deleted.');
        self::assertSelectorNotExists('#comments .card');
    }

    public function testEmptyCommentIsRejected(): void
    {
        [$client] = $this->setUpConference();

        $client->request('GET', self::OPENING);
        $client->submitForm('Add note', ['talk_comment[body]' => '   ']);
        $client->followRedirect();

        self::assertSelectorTextContains('.alert', 'The note could not be saved.');
        self::assertSelectorNotExists('#comments .card');
    }

    public function testCommentsArePrivate(): void
    {
        [$client] = $this->setUpConference();
        $client->request('GET', self::OPENING);
        $client->submitForm('Add note', ['talk_comment[body]' => 'My secret note']);
        $crawler = $client->followRedirect();
        $editUrl = (string) $crawler->filter('#comments .card')->selectLink('Edit')->link()->getUri();

        $client->loginUser(self::createUser('grace@example.org', 'Grace'));
        $client->request('GET', self::OPENING);
        self::assertSelectorTextNotContains('main', 'My secret note');

        $client->request('GET', $editUrl);
        self::assertResponseStatusCodeSame(404);
    }

    public function testCancelledTalksAreOnlyShownWhenMarked(): void
    {
        [$client] = $this->setUpConference();
        $crawler = $client->request('GET', self::SCHEDULE.'?q=rails');
        $client->submit($crawler->filter('.talk-row button[value="maybe"]')->form());

        // Talks 102 and 103 disappear from the schedule.
        ScheduleServer::queueFixture('example.xml', [
            '5f3c1e2a-7b8d-4c9e-a0f1-000000000102' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202',
            '5f3c1e2a-7b8d-4c9e-a0f1-000000000103' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000203',
        ]);
        // The client reboots the kernel, so load the conference from the new entity manager.
        $conference = self::entityManager()->getRepository(Conference::class)->findOneBy(['slug' => 'excamp26']);
        self::assertNotNull($conference);
        self::getContainer()->get(ScheduleImporter::class)->import($conference, ImportTrigger::Manual);

        $crawler = $client->request('GET', self::SCHEDULE.'?q=rails');
        self::assertSame(2, $crawler->filter('.talk-row')->count());
        self::assertSelectorTextContains('.talk-row.is-cancelled', 'Cancelled');

        $this->assertTitles($client, ['q' => 'soldering'], ['Soldering Workshop']);
        self::assertSelectorNotExists('.talk-row.is-cancelled');
    }

    public function testTalksWithoutRoomHaveATabOfTheirOwn(): void
    {
        [$client] = $this->setUpConference(fixture: 'example.v2.json');

        // The days leave out the talks without a room.
        $crawler = $this->assertTitles($client, [], ['Opening Ceremony', 'Mapping the Rails', 'Soldering Workshop']);
        self::assertSelectorTextContains('[role="status"]', '3 talks of 5');
        $this->assertTitles($client, ['day' => '2026-08-14'], ['Opening Ceremony', 'Mapping the Rails']);

        // They have a tab of their own, across all days, with the location if the schedule gives one.
        $tab = $crawler->filter('.day-tabs a:contains("No room")');
        // The last tab, without a count.
        self::assertSame('No room', $crawler->filter('.day-tabs .nav-link')->last()->text());
        $crawler = $client->click($tab->link());
        self::assertSelectorExists('.day-tabs a[aria-current="page"]:contains("No room")');
        self::assertSame(['Late Night Lockpicking', 'Tea Meetup'], $crawler->filter('.talk-row .talk-title a')->each(static fn ($node): string => $node->text()));
        self::assertStringContainsString('Lockpicking Village', $crawler->filter('.talk-row')->first()->text());
        self::assertSelectorExists('#filter-room option[value="none"][selected]');
        // The tab's own filter does not open the filter form.
        self::assertSelectorNotExists('details.schedule-filter[open]');
        // The other tabs drop it.
        self::assertStringNotContainsString('room=', (string) $crawler->filter('.day-tabs a:contains("All")')->attr('href'));

        // Search finds them, and marked ones join their days.
        $this->assertTitles($client, ['q' => 'lockpicking'], ['Late Night Lockpicking']);
        $client->submit($client->getCrawler()->filter('.talk-row button[value="maybe"]')->form());
        $this->assertTitles($client, ['day' => '2026-08-14'], ['Opening Ceremony', 'Mapping the Rails', 'Late Night Lockpicking']);

        $client->request('GET', self::SCHEDULE.'/talks/5f3c1e2a-7b8d-4c9e-a0f1-000000000104');
        // In place of the room, marked as free text.
        self::assertSelectorTextContains('.conference-facts', "RoomLockpicking Village Free text from the schedule, not one of the conference's rooms.");
        self::assertSelectorNotExists('.conference-facts dd a:contains("Lockpicking Village")');
    }

    public function testNoRoomTabOnlyWithTalksWithoutRoom(): void
    {
        [$client] = $this->setUpConference();

        $client->request('GET', self::SCHEDULE);
        self::assertSelectorNotExists('.day-tabs a:contains("No room")');
        self::assertSelectorNotExists('#filter-room option[value="none"]');
    }

    public function testTimelineView(): void
    {
        [$client] = $this->setUpConference();

        $client->followRedirects();
        $crawler = $client->request('GET', '/conferences/excamp26?mark=&q=');
        $crawler = $client->click($crawler->selectLink('Timeline')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.view-switch a[aria-current="page"]:contains("Timeline")');
        self::assertSame(['Hall A', 'Hall B'], $crawler->filter('#timeline-1 .timeline-room')->each(static fn ($node): string => $node->text()));
        self::assertSame(['Opening Ceremony', 'Mapping the Rails'], $crawler->filter('#timeline-1 .timeline-title')->each(static fn ($node): string => $node->text()));
        // A small icon after the time of talks that will not be recorded.
        self::assertSame(['Soldering Workshop'], $crawler->filter('.timeline-item:has(.timeline-time .no-recording) .timeline-title')->each(static fn ($node): string => $node->text()));

        // Positions are set in a style element that the CSP allows by nonce.
        $style = $crawler->filter('style');
        self::assertCount(1, $style);
        $nonce = (string) $style->attr('nonce');
        self::assertNotSame('', $nonce);
        self::assertStringContainsString("style-src 'self' 'nonce-".$nonce."'", (string) $client->getResponse()->headers->get('Content-Security-Policy'));
        // As custom properties, which app.css places with rooms or time across.
        self::assertStringContainsString('{ --start: 2; --end: 8; --line: 2; --span: 1; }', $style->text());
        // A column per lane, sized from the room width (see app.css), for the timeline and the room names in its heading.
        self::assertStringContainsString('#timeline-1, #timeline-rooms-1 { --rooms: 2; --lanes: 2; --slots: ', $style->text());
        self::assertStringContainsString('--room-tracks: repeat(1, max(var(--timeline-lane-min), calc(var(--timeline-room) / 1))) repeat(1, ', $style->text());

        // The room names for the sticky day heading, and the position bar, are shown by app.js.
        self::assertSelectorExists('section .timeline-head > h2.day-heading#day-1');
        self::assertSelectorExists('#day-1 + .timeline-rooms-viewport[hidden] > #timeline-rooms-1 + .timeline-bar');
        self::assertSame(['Hall A', 'Hall B'], $crawler->filter('#timeline-rooms-1 .timeline-room')->each(static fn ($node): string => $node->text()));
        self::assertSelectorExists('.timeline-scroll[data-timeline] > #timeline-1');
        // All days have the same rooms, so they scroll sideways together.
        self::assertSame(['Hall A', 'Hall B'], $crawler->filter('#timeline-2 > .timeline-room')->each(static fn ($node): string => $node->text()));
        self::assertSame('10:00', $crawler->filter('#timeline-1 .timeline-hour > span')->first()->text());
        // With time across, the heading shows the hours instead.
        self::assertSame('10:00', $crawler->filter('#timeline-rooms-1 > .timeline-hour > span')->first()->text());

        // The round button swaps the axes by link.
        self::assertSelectorNotExists('.timeline-days.is-time-across');
        $crawler = $client->click($crawler->filter('a.timeline-axes-toggle')->link());
        self::assertSelectorExists('.timeline-days.is-time-across > section.timeline-day');
        self::assertStringContainsString('axes=rooms&remember=axes', (string) $crawler->filter('a.timeline-axes-toggle')->attr('href'));
        // The size slider and its buttons are shown by app.js, which also fills the readout.
        self::assertSame(['-1', '1'], $crawler->filter('.timeline-size[hidden] > button')->extract(['data-timeline-size']));
        self::assertSelectorExists('.timeline-size .form-range > input[type="range"][min="1"][max="6"][value="5"][list="timeline-sizes"]');
        self::assertSelectorCount(6, 'datalist#timeline-sizes > option');
        self::assertSelectorExists('#timeline-readout[hidden] a');
        self::assertStringContainsString('.timeline-days { --day-slots: ', $crawler->filter('style')->text());
        // An inline script applies the stored size early, allowed by the same nonce.
        self::assertSame($crawler->filter('style')->attr('nonce'), $crawler->filter('.timeline-days > script')->attr('nonce'));
        // Only on the timeline.
        $client->request('GET', '/conferences/excamp26?view=list&axes=time');
        self::assertSelectorNotExists('.timeline-days');
        $crawler = $client->request('GET', '/conferences/excamp26?view=timeline&axes=time');

        // The tabs and the filter keep the view a link asked for.
        self::assertStringContainsString('view=timeline&axes=time', (string) $crawler->filter('.day-tabs a')->first()->attr('href'));
        self::assertSelectorExists('form input[type="hidden"][name="axes"][value="time"]');
        // A GET form: submitForm() would send POST.
        $crawler = $client->submit($crawler->selectButton('Filter')->form(), ['q' => 'rails']);
        self::assertSame(['Mapping the Rails'], $crawler->filter('.timeline-title')->each(static fn ($node): string => $node->text()));
        $client->click($crawler->selectLink('List')->link());
        self::assertSelectorNotExists('.timeline');
        self::assertSelectorTextContains('.talk-title', 'Mapping the Rails');
    }

    /**
     * @param array<string, string> $replacements for the schedule fixture
     * @param string                $fixture      the schedule fixture
     *
     * @return array{KernelBrowser, User, Conference}
     */
    private function setUpConference(array $replacements = [], string $fixture = 'example.xml'): array
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $user = self::createUser();
        $client->loginUser($user);

        ScheduleServer::queueFixture($fixture, $replacements);
        $conference = self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);

        return [$client, $user, $conference];
    }

    /**
     * Adds a talk on the first day of the conference, optionally with a mark.
     */
    private function addTalk(Conference $conference, string $title, string $time, int $minutes, ?Room $room, ?User $user = null, MarkLevel $level = MarkLevel::Maybe): Talk
    {
        $now = new \DateTimeImmutable();
        $entityManager = self::entityManager();
        $conference = $entityManager->getReference(Conference::class, $conference->getId());
        self::assertNotNull($conference);
        $room = null === $room ? null : $entityManager->getReference(Room::class, $room->getId());
        $parsed = new ParsedTalk(Uuid::v4(), $title, new \DateTimeImmutable('2026-08-14T'.$time.':00+02:00'), $minutes);
        $talk = new Talk($conference, $parsed->guid, $now);
        $talk->update($parsed, $room, []);
        $entityManager->persist($talk);
        if (null !== $user) {
            $user = $entityManager->getReference(User::class, $user->getId());
            self::assertNotNull($user);
            $entityManager->persist(new TalkMark($user, $talk, $level, $now));
        }
        $entityManager->flush();

        return $talk;
    }

    private function hideRoom(User $user, string $name): void
    {
        $entityManager = self::entityManager();
        $user = $entityManager->getReference(User::class, $user->getId());
        $room = $entityManager->getRepository(Room::class)->findOneBy(['name' => $name]);
        self::assertNotNull($user);
        self::assertNotNull($room);
        $entityManager->persist(new HiddenRoom($user, $room, new \DateTimeImmutable()));
        $entityManager->flush();
    }

    /**
     * @param array<string, string> $query
     * @param list<string>          $titles
     */
    private function assertTitles(KernelBrowser $client, array $query, array $titles): Crawler
    {
        $crawler = $client->request('GET', self::SCHEDULE.'?'.http_build_query($query));
        self::assertResponseIsSuccessful();
        self::assertSame($titles, $crawler->filter('.talk-row .talk-title a')->each(static fn ($node): string => $node->text()), http_build_query($query));

        return $crawler;
    }
}
