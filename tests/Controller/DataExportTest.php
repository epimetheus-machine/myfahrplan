<?php

namespace App\Tests\Controller;

use App\Entity\ConferencePerson;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\HiddenRoom;
use App\Entity\MarkLevel;
use App\Entity\NotificationType;
use App\Entity\ScheduleSeen;
use App\Entity\SpeakerFavorite;
use App\Entity\Talk;
use App\Entity\TalkComment;
use App\Entity\TalkMark;
use App\Entity\TalkTag;
use App\Entity\TalkWatch;
use App\Entity\User;
use App\Entity\UserAvatar;
use App\Entity\Visibility;
use App\Entity\WatchKind;
use App\Notification\Notifier;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

final class DataExportTest extends WebTestCase
{
    use AccountFactoryTrait;

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testLoginRequired(): void
    {
        $client = self::createClient();

        $client->request('GET', '/account/export');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testExportContainsEverythingTheUserStored(): void
    {
        $client = self::createClient();
        $ada = self::createUser();
        $grace = self::createUser('grace@example.org', 'Grace');
        $client->loginUser($ada);

        ScheduleServer::queueFixture('example.xml');
        self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);
        $entityManager = self::entityManager();
        $talk = $entityManager->getRepository(Talk::class)->findOneBy(['guid' => Uuid::fromString('5f3c1e2a-7b8d-4c9e-a0f1-000000000101')]);
        self::assertNotNull($talk);
        $carol = $entityManager->getRepository(ConferencePerson::class)->findOneBy(['name' => 'Carol Example'])?->getSpeakerIdentity();
        self::assertNotNull($carol);

        $now = new \DateTimeImmutable();
        $group = new Group('Hackers', $now);
        $entityManager->persist($group);
        $entityManager->persist(new GroupMembership($group, $ada, $now));
        $entityManager->persist(new TalkMark($ada, $talk, MarkLevel::Attending, $now, Visibility::Groups));
        $entityManager->persist(new TalkComment($ada, $talk, 'Sit in the **front**.', $now));
        $entityManager->persist(new TalkTag($ada, $talk, 'Must see', $now));
        $ada = $entityManager->find(User::class, $ada->getId());
        self::assertNotNull($ada);
        $entityManager->persist(new UserAvatar($ada, 'webp image', $now));
        $ada->setAvatarVersion('0123456789abcdef');
        $watch = new TalkWatch($ada, $talk);
        $watch->setWatched(WatchKind::Recording, true, new \DateTimeImmutable('2026-08-20 18:00:00 UTC'));
        $entityManager->persist($watch);
        $entityManager->persist(new SpeakerFavorite($ada, $carol, $now));
        $room = $talk->getRoom();
        self::assertNotNull($room);
        $entityManager->persist(new HiddenRoom($ada, $room, new \DateTimeImmutable('2026-08-14 09:00:00 UTC')));
        $conference = $talk->getConference();
        $entityManager->persist(new ScheduleSeen($ada, $conference, new \DateTimeImmutable('2026-08-14 10:00:00 UTC')));
        self::getContainer()->get(Notifier::class)->send($ada, NotificationType::AddedToGroup, ['group' => ['id' => $group->getId()->toRfc4122(), 'name' => 'Hackers']]);
        // Other users' data stays out.
        $entityManager->persist(new TalkComment($grace, $talk, 'Grace was here.', $now));
        $entityManager->flush();

        $client->request('GET', '/account/data');
        $client->clickLink('Download your data');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertMatchesRegularExpression('/^attachment; filename=myfahrplan-export-\d{4}-\d{2}-\d{2}\.json$/', (string) $client->getResponse()->headers->get('Content-Disposition'));
        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('Grace was here.', $content);
        self::assertStringNotContainsString('$argon2', $content);
        self::assertStringNotContainsString('$2y$', $content);

        $data = json_decode($content, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('myfahrplan-export', $data['format']);
        self::assertSame(1, $data['version']);
        self::assertSame(['email' => 'ada@example.org', 'displayName' => 'Ada'], array_intersect_key($data['account'], ['email' => 1, 'displayName' => 1]));
        self::assertSame(['Hackers'], array_column($data['groups'], 'name'));
        self::assertSame('data:image/webp;base64,'.base64_encode('webp image'), $data['account']['avatar']);

        $talkRef = [
            'guid' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000101',
            'title' => 'Opening Ceremony',
            'startsAt' => '2026-08-14T08:00:00+00:00',
            'cancelled' => false,
            'conference' => ['slug' => 'excamp26', 'title' => 'Example Camp 2026'],
        ];
        self::assertCount(1, $data['marks']);
        self::assertSame($talkRef, $data['marks'][0]['talk']);
        self::assertSame(['attending', 'groups'], [$data['marks'][0]['level'], $data['marks'][0]['visibility']]);
        self::assertSame([['talk' => $talkRef, 'venueAt' => null, 'recordingAt' => '2026-08-20T18:00:00+00:00']], $data['watched']);
        self::assertSame(['Sit in the **front**.'], array_column($data['notes'], 'body'));
        self::assertSame(['Must see'], array_column($data['tags'], 'label'));
        self::assertSame(['Carol Example'], array_column($data['favoriteSpeakers'], 'name'));
        self::assertSame([['conference' => ['slug' => 'excamp26', 'title' => 'Example Camp 2026'], 'seenAt' => '2026-08-14T10:00:00+00:00']], $data['seenSchedules']);
        self::assertSame([['conference' => ['slug' => 'excamp26', 'title' => 'Example Camp 2026'], 'room' => 'Hall A', 'createdAt' => '2026-08-14T09:00:00+00:00']], $data['hiddenRooms']);
        self::assertSame(['added_to_group'], array_column($data['notifications'], 'type'));
    }
}
