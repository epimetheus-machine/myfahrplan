<?php

namespace App\Tests\Controller;

use App\Entity\Conference;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\MarkLevel;
use App\Entity\TalkMark;
use App\Repository\TalkRepository;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DashboardTest extends WebTestCase
{
    use AccountFactoryTrait;
    use ClockSensitiveTrait;

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testOwnConferencesComeFirst(): void
    {
        $client = self::createClient();
        $ada = self::createUser();
        // Three conferences from the same schedule: excamp26, excamp26-2 and excamp26-3.
        $importer = self::getContainer()->get(ScheduleImporter::class);
        $conferences = [];
        for ($i = 0; $i < 3; ++$i) {
            ScheduleServer::queueFixture('example.xml');
            $conferences[] = $importer->createConference(ScheduleServer::URL, 60);
        }
        [$marked, $grouped] = $conferences;
        $now = new \DateTimeImmutable();
        $entityManager = self::entityManager();

        // Ada marked a talk at the first and plans the second with a group.
        $talk = self::getContainer()->get(TalkRepository::class)->findOneBy(['conference' => $marked]);
        self::assertNotNull($talk);
        $entityManager->persist(new TalkMark($ada, $talk, MarkLevel::Attending, $now));
        $crew = new Group('Crew', $now);
        $crew->addConference($grouped);
        $entityManager->persist($crew);
        $entityManager->persist(new GroupMembership($crew, $ada, $now));
        $entityManager->flush();

        $client->loginUser($ada);
        $client->request('GET', '/conferences');

        self::assertSelectorCount(2, '#own-conferences .card');
        self::assertSelectorExists('#own-conferences a[href="/conferences/excamp26"]');
        self::assertSelectorExists('#own-conferences a[href="/conferences/excamp26-2"]');
        self::assertSelectorTextContains('#own-conferences', '1 marked by you');
        self::assertSelectorTextContains('#own-conferences', 'With your group Crew');
        self::assertSelectorCount(1, '#other-conferences .card');
        self::assertSelectorExists('#other-conferences a[href="/conferences/excamp26-3"]');
    }

    public function testWithoutOwnConferences(): void
    {
        $client = self::createClient();
        ScheduleServer::queueFixture('example.xml');
        self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);

        $client->loginUser(self::createUser());
        $client->request('GET', '/conferences');

        self::assertSelectorTextContains('#own-conferences', 'Conferences appear here once you mark a talk');
        self::assertSelectorCount(1, '#other-conferences .card');
    }

    public function testWithoutConferences(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser());
        $client->request('GET', '/conferences');

        self::assertSelectorTextContains('main', 'There are no conferences yet.');
        self::assertSelectorNotExists('#own-conferences');
        self::assertSelectorExists('#nav-drawer a[href="/conferences"][aria-current="page"]');
    }

    public function testHomeLeadsToTheConferenceOnNowOrNext(): void
    {
        $client = self::createClient();
        $ada = self::createUser();
        $importer = self::getContainer()->get(ScheduleImporter::class);
        $conferences = [];
        for ($i = 0; $i < 3; ++$i) {
            ScheduleServer::queueFixture('example.xml');
            $conferences[] = $importer->createConference(ScheduleServer::URL, 60);
        }
        [$early, $own, $late] = $conferences;
        self::setDates($early, '2026-08-01', '2026-08-03');
        self::setDates($own, '2026-08-10', '2026-08-12');
        self::setDates($late, '2026-08-20', '2026-08-23');
        $client->loginUser($ada);

        // Without own conferences: the one on now, else the next.
        self::mockTime('2026-08-02 12:00:00 UTC');
        $client->request('GET', '/');
        self::assertResponseRedirects('/conferences/excamp26');
        self::mockTime('2026-08-05 12:00:00 UTC');
        $client->request('GET', '/');
        self::assertResponseRedirects('/conferences/excamp26-2');

        // The user's own conference comes first, even if another is on now.
        $talk = self::getContainer()->get(TalkRepository::class)->findOneBy(['conference' => $own]);
        self::assertNotNull($talk);
        $user = self::findUser('ada@example.org');
        self::assertNotNull($user);
        self::entityManager()->persist(new TalkMark($user, $talk, MarkLevel::Maybe, new \DateTimeImmutable()));
        self::entityManager()->flush();
        self::mockTime('2026-08-02 12:00:00 UTC');
        $client->request('GET', '/');
        self::assertResponseRedirects('/conferences/excamp26-2');

        // Its last day counts, in the conference's time zone (Europe/Berlin).
        self::mockTime('2026-08-12 21:59:00 UTC');
        $client->request('GET', '/');
        self::assertResponseRedirects('/conferences/excamp26-2');
        self::mockTime('2026-08-12 22:00:00 UTC');
        $client->request('GET', '/');
        self::assertResponseRedirects('/conferences/excamp26-3');

        // When all are over, the list of conferences, which the menu links to.
        self::mockTime('2026-09-01 12:00:00 UTC');
        $client->request('GET', '/');
        self::assertResponseRedirects('/conferences');
        $client->followRedirect();
        self::assertSelectorExists('#nav-drawer a[href="/conferences"][aria-current="page"]');
    }

    private static function setDates(Conference $conference, string $start, string $end): void
    {
        self::entityManager()->createQuery('UPDATE '.Conference::class.' c SET c.startDate = :start, c.endDate = :end WHERE c.id = :id')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->setParameter('id', $conference->getId(), 'uuid')
            ->execute();
    }
}
