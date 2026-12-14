<?php

namespace App\Tests\Notification;

use App\Entity\Conference;
use App\Entity\ConferencePerson;
use App\Entity\ImportTrigger;
use App\Entity\MarkLevel;
use App\Entity\Notification;
use App\Entity\NotificationType;
use App\Entity\SpeakerFavorite;
use App\Entity\SpeakerMatchSuggestion;
use App\Entity\Talk;
use App\Entity\TalkMark;
use App\Entity\TalkTag;
use App\Entity\User;
use App\Notification\NotificationFormatter;
use App\Notification\Notifier;
use App\Repository\NotificationRepository;
use App\Schedule\ScheduleImporter;
use App\Scheduler\PruneNotificationsTask;
use App\Speaker\SpeakerMerger;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

final class NotificationTest extends KernelTestCase
{
    use AccountFactoryTrait;
    use ClockSensitiveTrait;

    private const string OPENING = '5f3c1e2a-7b8d-4c9e-a0f1-000000000101';
    private const string RAILS = '5f3c1e2a-7b8d-4c9e-a0f1-000000000102';
    private const string WORKSHOP = '5f3c1e2a-7b8d-4c9e-a0f1-000000000103';

    /** The opening moves by 30 minutes, and the description changes. */
    private const array MOVE_OPENING = [
        '<date>2026-08-14T10:00:00+02:00</date>' => '<date>2026-08-14T10:30:00+02:00</date>',
        'Welcome to Example Camp.' => 'Welcome to Example Camp 2026.',
    ];

    protected function setUp(): void
    {
        self::bootKernel();
        // Before the conference in the fixture (August 14–15, 2026).
        self::mockTime('2026-08-01 12:00:00 UTC');
    }

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testMarkedTalkChanges(): void
    {
        $conference = $this->importConference(ScheduleServer::URL);
        $ada = self::createUser();
        $grace = self::createUser('grace@example.org', 'Grace');
        $this->mark($ada, $conference, self::OPENING, MarkLevel::Attending);
        $this->mark($ada, $conference, self::RAILS, MarkLevel::Maybe);
        $this->mark($ada, $conference, self::WORKSHOP, MarkLevel::Attending);
        // Watching later does not depend on time and room.
        $this->mark($grace, $conference, self::OPENING, MarkLevel::WatchLater);

        $this->reimport($conference, self::MOVE_OPENING + [self::RAILS => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202']);

        $notifications = $this->notifications($ada, NotificationType::TalkChanged);
        self::assertCount(2, $notifications);
        $byTalk = [];
        foreach ($notifications as $notification) {
            self::assertSame(NotificationType::TalkChanged, $notification->getType());
            $byTalk[$notification->getPayload()['talk']['guid']] = $notification->getPayload();
        }

        // The description change is left out; only what matters for attending.
        self::assertSame([
            'change' => 'updated',
            'fields' => ['start' => ['old' => '2026-08-14T08:00:00+00:00', 'new' => '2026-08-14T08:30:00+00:00']],
            'talk' => ['guid' => self::OPENING, 'title' => 'Opening Ceremony'],
            'conference' => ['slug' => 'excamp26', 'title' => 'Example Camp 2026', 'timeZone' => 'Europe/Berlin'],
        ], $byTalk[self::OPENING]);
        self::assertSame('cancelled', $byTalk[self::RAILS]['change']);
        self::assertSame([], $this->notifications($grace, NotificationType::TalkChanged));
    }

    public function testUnreadChangesAreCombined(): void
    {
        $conference = $this->importConference(ScheduleServer::URL);
        $ada = self::createUser();
        $this->mark($ada, $conference, self::OPENING, MarkLevel::Attending);

        $this->reimport($conference, self::MOVE_OPENING);
        $this->reimport($conference, ['<date>2026-08-14T10:00:00+02:00</date>' => '<date>2026-08-14T11:00:00+02:00</date>', '<room>Hall A</room>' => '<room>Hall C</room>']);

        $notifications = $this->notifications($ada, NotificationType::TalkChanged);
        self::assertCount(1, $notifications);
        self::assertSame([
            'start' => ['old' => '2026-08-14T08:00:00+00:00', 'new' => '2026-08-14T09:00:00+00:00'],
            'room' => ['old' => 'Hall A', 'new' => 'Hall C'],
        ], $notifications[0]->getPayload()['fields']);

        // Back to the original schedule: nothing left to tell.
        $this->reimport($conference, []);
        self::assertSame([], $this->notifications($ada, NotificationType::TalkChanged));

        // Read notifications are not changed; a new one is sent.
        $this->reimport($conference, self::MOVE_OPENING);
        $this->repository()->markAllRead($ada, new \DateTimeImmutable());
        $this->reimport($conference, []);
        self::assertCount(2, $this->notifications($ada, NotificationType::TalkChanged));
    }

    public function testCancelledAndBackWhileUnread(): void
    {
        $conference = $this->importConference(ScheduleServer::URL);
        $ada = self::createUser();
        $this->mark($ada, $conference, self::RAILS, MarkLevel::Attending);

        $this->reimport($conference, [self::RAILS => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202']);
        self::assertSame('cancelled', $this->notifications($ada, NotificationType::TalkChanged)[0]->getPayload()['change']);

        $this->reimport($conference, ['<room>Hall B</room>' => '<room>Hall C</room>']);
        $notifications = $this->notifications($ada, NotificationType::TalkChanged);
        self::assertCount(1, $notifications);
        self::assertSame('updated', $notifications[0]->getPayload()['change']);
        self::assertSame(['room' => ['old' => 'Hall B', 'new' => 'Hall C']], $notifications[0]->getPayload()['fields']);
    }

    public function testNoNotificationsForPastTalks(): void
    {
        $conference = $this->importConference(ScheduleServer::URL);
        $ada = self::createUser();
        $this->mark($ada, $conference, self::OPENING, MarkLevel::Attending);

        self::mockTime('2026-09-01 12:00:00 UTC');
        $this->reimport($conference, self::MOVE_OPENING);

        self::assertSame([], $this->notifications($ada));
    }

    public function testFavoriteSpeakerAppearsAtNewConference(): void
    {
        $first = $this->importConference(ScheduleServer::URL);
        $ada = self::createUser();
        $this->favorite($ada, $first, 'Carol Example');
        $grace = self::createUser('grace@example.org', 'Grace');

        $second = $this->importConference('https://schedule.example.org/2027/schedule.xml');

        self::assertSame([], $this->notifications($grace));
        $notifications = $this->notifications($ada);
        self::assertCount(1, $notifications);
        self::assertSame(NotificationType::SpeakerAppears, $notifications[0]->getType());
        $payload = $notifications[0]->getPayload();
        self::assertSame('Carol Example', $payload['speaker']['name']);
        self::assertSame($second->getSlug(), $payload['conference']['slug']);
        self::assertSame(['Mapping the Rails', 'Soldering Workshop'], array_column($payload['talks'], 'title'));

        // Only once per speaker and conference.
        $this->reimport($second, ['Mapping the Rails' => 'Mapping the Railways']);
        self::assertCount(1, $this->notifications($ada));
    }

    public function testNoNotificationForPastConferences(): void
    {
        $first = $this->importConference(ScheduleServer::URL);
        $ada = self::createUser();
        $this->favorite($ada, $first, 'Carol Example');

        self::mockTime('2026-09-01 12:00:00 UTC');
        $this->importConference('https://schedule.example.org/2027/schedule.xml');

        self::assertSame([], $this->notifications($ada));
    }

    public function testMergeTellsAboutTheOtherConferences(): void
    {
        $first = $this->importConference(ScheduleServer::URL);
        $second = $this->importConference('https://other.example.net/schedule.xml');
        $ada = self::createUser();
        $this->favorite($ada, $second, 'Carol Example');
        self::assertSame([], $this->notifications($ada));

        $suggestion = $this->entityManager()->getRepository(SpeakerMatchSuggestion::class)->findOneBy([
            'conferencePerson' => $this->person($second, 'Carol Example'),
        ]);
        self::assertNotNull($suggestion);
        self::getContainer()->get(SpeakerMerger::class)->accept($suggestion);

        $notifications = $this->notifications($ada);
        self::assertCount(1, $notifications);
        self::assertSame($first->getSlug(), $notifications[0]->getPayload()['conference']['slug']);
    }

    public function testNewTalksForUsersWithMarksOrTags(): void
    {
        $conference = $this->importConference(ScheduleServer::URL);
        $ada = self::createUser();
        $grace = self::createUser('grace@example.org', 'Grace');
        $linus = self::createUser('linus@example.org', 'Linus');
        $this->mark($ada, $conference, self::OPENING, MarkLevel::WatchLater);
        $opening = $this->entityManager()->getRepository(Talk::class)->findOneBy(['conference' => $conference, 'guid' => Uuid::fromString(self::OPENING)]);
        self::assertNotNull($opening);
        $this->entityManager()->persist(new TalkTag($grace, $opening, 'Maybe', new \DateTimeImmutable()));
        $this->entityManager()->flush();

        // A day later, the rails talk comes back as a new talk, in a new room.
        self::mockTime('2026-08-02 12:00:00 UTC');
        $replacements = [self::RAILS => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202', 'Hall B' => 'Hall C'];
        $this->reimport($conference, $replacements);

        $expected = [
            'conference' => ['slug' => 'excamp26', 'title' => 'Example Camp 2026'],
            'talks' => [['guid' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202', 'title' => 'Mapping the Rails']],
            'talkCount' => 1,
            'rooms' => ['Hall C'],
        ];
        foreach ([$ada, $grace] as $user) {
            $notifications = $this->notifications($user, NotificationType::NewTalks);
            self::assertCount(1, $notifications);
            self::assertSame($expected, $notifications[0]->getPayload());
        }
        // Without marks or tags, the conference is none of the user's business.
        self::assertSame([], $this->notifications($linus));

        // Another import while unread adds to the notification.
        self::mockTime('2026-08-03 12:00:00 UTC');
        $this->reimport($conference, $replacements + [self::WORKSHOP => '5f3c1e2a-7b8d-4c9e-a0f1-000000000203']);
        $notifications = $this->notifications($ada, NotificationType::NewTalks);
        self::assertCount(1, $notifications);
        self::assertSame(2, $notifications[0]->getPayload()['talkCount']);
        self::assertSame(['Mapping the Rails', 'Soldering Workshop'], array_column($notifications[0]->getPayload()['talks'], 'title'));

        $text = self::getContainer()->get(NotificationFormatter::class)->format($notifications[0]);
        self::assertSame('2 new talks at Example Camp 2026', $text->title);
        self::assertSame("• Mapping the Rails\n• Soldering Workshop\nNew room: Hall C", $text->body());
        self::assertStringEndsWith('/conferences/excamp26?mark=new', $text->url);
    }

    public function testNoNewTalksNotificationForPastTalks(): void
    {
        $conference = $this->importConference(ScheduleServer::URL);
        $ada = self::createUser();
        $this->mark($ada, $conference, self::OPENING, MarkLevel::Attending);

        self::mockTime('2026-08-20 12:00:00 UTC');
        $this->reimport($conference, [self::RAILS => '5f3c1e2a-7b8d-4c9e-a0f1-000000000202']);
        self::assertSame([], $this->notifications($ada, NotificationType::NewTalks));
    }

    public function testPruneDeletesOldReadNotifications(): void
    {
        $ada = self::createUser();
        $notifier = self::getContainer()->get(Notifier::class);
        $old = $notifier->send($ada, NotificationType::AddedToGroup, ['group' => ['id' => Uuid::v7()->toRfc4122(), 'name' => 'Old']]);
        $this->entityManager()->flush();
        $this->repository()->markAllRead($ada, new \DateTimeImmutable());

        self::mockTime('2026-12-01 12:00:00 UTC');
        $unread = $notifier->send($ada, NotificationType::AddedToGroup, ['group' => ['id' => Uuid::v7()->toRfc4122(), 'name' => 'Unread']]);
        $this->entityManager()->flush();

        self::getContainer()->get(PruneNotificationsTask::class)();

        $this->entityManager()->clear();
        self::assertNull($this->repository()->find($old->getId()));
        self::assertNotNull($this->repository()->find($unread->getId()));
    }

    private function importConference(string $url): Conference
    {
        ScheduleServer::queueFixture('example.xml');

        return self::getContainer()->get(ScheduleImporter::class)->createConference($url, 60);
    }

    /**
     * @param array<string, string> $replacements applied to example.xml
     */
    private function reimport(Conference $conference, array $replacements): void
    {
        ScheduleServer::queueFixture('example.xml', $replacements);
        self::getContainer()->get(ScheduleImporter::class)->import($conference, ImportTrigger::Manual);
    }

    private function mark(User $user, Conference $conference, string $guid, MarkLevel $level): void
    {
        $talk = $this->entityManager()->getRepository(Talk::class)->findOneBy(['conference' => $conference, 'guid' => Uuid::fromString($guid)]);
        self::assertNotNull($talk);
        $this->entityManager()->persist(new TalkMark($user, $talk, $level, new \DateTimeImmutable()));
        $this->entityManager()->flush();
    }

    private function favorite(User $user, Conference $conference, string $name): void
    {
        $identity = $this->person($conference, $name)->getSpeakerIdentity();
        self::assertNotNull($identity);
        $this->entityManager()->persist(new SpeakerFavorite($user, $identity, new \DateTimeImmutable()));
        $this->entityManager()->flush();
    }

    private function person(Conference $conference, string $name): ConferencePerson
    {
        $person = $this->entityManager()->getRepository(ConferencePerson::class)->findOneBy(['conference' => $conference, 'name' => $name]);
        self::assertNotNull($person);

        return $person;
    }

    /**
     * @return list<Notification>
     */
    private function notifications(User $user, ?NotificationType $type = null): array
    {
        return array_values(array_filter(
            $this->repository()->findLatestByUser($user),
            static fn (Notification $notification): bool => null === $type || $notification->getType() === $type,
        ));
    }

    private function repository(): NotificationRepository
    {
        return self::getContainer()->get(NotificationRepository::class);
    }
}
