<?php

namespace App\Tests\Controller;

use App\Entity\ImportTrigger;
use App\Entity\MarkLevel;
use App\Entity\Talk;
use App\Entity\TalkMark;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

final class NotificationControllerTest extends WebTestCase
{
    use AccountFactoryTrait;
    use ClockSensitiveTrait;

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testLoginRequired(): void
    {
        $client = self::createClient();

        $client->request('GET', '/notifications');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testEmptyPage(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser());

        $client->request('GET', '/notifications');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'No notifications yet.');
        self::assertSelectorNotExists('.nav-notifications .badge');
    }

    public function testAddedToGroupAndReading(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $grace = self::createUser('grace@example.org', 'Grace');
        $client->loginUser(self::createUser('admin@example.org', 'Admin', admin: true));
        $client->request('GET', '/admin/groups');
        $client->submitForm('Create group', ['group[name]' => 'Hackers']);
        $client->followRedirect();
        $client->submitForm('Add', ['user' => $grace->getId()->toRfc4122()]);

        $client->loginUser($grace);
        $client->request('GET', '/conferences');
        self::assertSelectorTextSame('.nav-notifications .badge', '1 unread');

        $crawler = $client->request('GET', '/notifications');
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        self::assertCount(1, $crawler->filter('.notification.is-unread'));
        self::assertSelectorTextContains('.notification', 'You were added to the group "Hackers".');
        // Viewing marks them as read.
        self::assertSelectorNotExists('.nav-notifications .badge');

        $client->request('GET', '/notifications');
        self::assertSelectorNotExists('.notification.is-unread');
        self::assertSelectorExists('.notification');
    }

    public function testTalkChange(): void
    {
        $client = self::createClient();
        self::mockTime('2026-08-01 12:00:00 UTC');
        $ada = self::createUser();
        $client->loginUser($ada);

        ScheduleServer::queueFixture('example.xml');
        $conference = self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);
        $talk = self::entityManager()->getRepository(Talk::class)->findOneBy(['guid' => Uuid::fromString('5f3c1e2a-7b8d-4c9e-a0f1-000000000101')]);
        self::assertNotNull($talk);
        self::entityManager()->persist(new TalkMark($ada, $talk, MarkLevel::Attending, new \DateTimeImmutable()));
        self::entityManager()->flush();

        ScheduleServer::queueFixture('example.xml', ['<date>2026-08-14T10:00:00+02:00</date>' => '<date>2026-08-15T09:00:00+02:00</date>', '<room>Hall A</room>' => '<room>Hall C</room>']);
        self::getContainer()->get(ScheduleImporter::class)->import($conference, ImportTrigger::Manual);

        $crawler = $client->request('GET', '/notifications');
        self::assertSelectorTextContains('.notification', 'Opening Ceremony at Example Camp 2026 changed.');
        self::assertSame(['Time', 'Room'], $crawler->filter('.notification-changes dt')->each(static fn ($node): string => $node->text()));
        self::assertSame('Aug 14, 2026, 10:00 → now Aug 15, 2026, 09:00', $crawler->filter('.notification-changes dd')->first()->text());
        self::assertSame('Hall A → now Hall C', $crawler->filter('.notification-changes dd')->last()->text());

        $client->click($crawler->selectLink('Opening Ceremony')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Opening Ceremony');
    }
}
