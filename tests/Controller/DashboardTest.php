<?php

namespace App\Tests\Controller;

use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\MarkLevel;
use App\Entity\TalkMark;
use App\Repository\TalkRepository;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DashboardTest extends WebTestCase
{
    use AccountFactoryTrait;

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

        $client->request('GET', '/');
        self::assertResponseRedirects('/conferences');
    }
}
