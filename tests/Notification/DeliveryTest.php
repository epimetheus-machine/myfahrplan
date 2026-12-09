<?php

namespace App\Tests\Notification;

use App\Entity\Notification;
use App\Entity\NotificationChannel;
use App\Entity\NotificationSettings;
use App\Entity\NotificationType;
use App\Entity\User;
use App\Message\DeliverNotifications;
use App\MessageHandler\DeliverNotificationsHandler;
use App\Notification\Notifier;
use App\Repository\NotificationRepository;
use App\Tests\AccountFactoryTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;

final class DeliveryTest extends KernelTestCase
{
    use AccountFactoryTrait;

    private const array TALK_PAYLOAD = [
        'change' => 'updated',
        'fields' => [
            'start' => ['old' => '2026-08-14T08:00:00+00:00', 'new' => '2026-08-15T07:30:00+00:00'],
            'room' => ['old' => 'Hall A', 'new' => 'Hall C'],
        ],
        'talk' => ['guid' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000101', 'title' => 'Opening Ceremony'],
        'conference' => ['slug' => 'excamp26', 'title' => 'Example Camp 2026', 'timeZone' => 'Europe/Berlin'],
    ];

    protected function setUp(): void
    {
        self::bootKernel();
    }

    protected function tearDown(): void
    {
        NtfyServer::reset();
        parent::tearDown();
    }

    public function testSendingQueuesOneDelayedDelivery(): void
    {
        $ada = self::createUser();
        $this->notifier()->send($ada, NotificationType::TalkChanged, self::TALK_PAYLOAD);
        $this->notifier()->send($ada, NotificationType::AddedToGroup, $this->groupPayload());
        self::entityManager()->flush();

        $sent = $this->transport()->getSent();
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(DeliverNotifications::class, $message);
        self::assertSame($ada->getId()->toRfc4122(), $message->userId);
        self::assertSame(Notifier::DELIVERY_DELAY * 1000, $sent[0]->last(DelayStamp::class)?->getDelay());
    }

    public function testNothingIsSentWithoutSettings(): void
    {
        $ada = self::createUser();
        $notification = $this->notifier()->send($ada, NotificationType::TalkChanged, self::TALK_PAYLOAD);
        self::entityManager()->flush();

        $this->deliver($ada);

        self::assertEmailCount(0);
        self::assertSame([], NtfyServer::requests());
        self::assertNotNull($notification->getDeliveredAt());
    }

    public function testEmailAndNtfy(): void
    {
        $ada = self::createUser();
        $this->configure($ada, email: [NotificationType::TalkChanged], ntfy: [NotificationType::TalkChanged, NotificationType::AddedToGroup], token: 'tk_secret');
        $this->notifier()->send($ada, NotificationType::TalkChanged, self::TALK_PAYLOAD);
        $this->notifier()->send($ada, NotificationType::AddedToGroup, $this->groupPayload());
        self::entityManager()->flush();

        $this->deliver($ada);

        // One e-mail with the talk change only.
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', 'ada@example.org');
        self::assertEmailSubjectContains($email, 'Opening Ceremony changed');
        self::assertEmailHtmlBodyContains($email, 'href="http://localhost/conferences/excamp26/talks/5f3c1e2a-7b8d-4c9e-a0f1-000000000101"');
        self::assertEmailHtmlBodyContains($email, 'Hall C');
        self::assertEmailHtmlBodyNotContains($email, 'Hackers');
        self::assertEmailTextBodyContains($email, 'Opening Ceremony');

        // One push message per notification.
        $requests = NtfyServer::requests();
        self::assertCount(2, $requests);
        self::assertSame('https://ntfy.example.org/', $requests[0]['url']);
        self::assertContains('Authorization: Bearer tk_secret', $requests[0]['headers']);
        self::assertSame([
            'topic' => 'mfp-ada',
            'title' => 'Opening Ceremony changed',
            'message' => "Example Camp 2026\nTime: Aug 14, 2026, 10:00 → Aug 15, 2026, 09:30\nRoom: Hall A → Hall C",
            'click' => 'http://localhost/conferences/excamp26/talks/5f3c1e2a-7b8d-4c9e-a0f1-000000000101',
        ], $requests[0]['body']);
        self::assertSame('You were added to the group "Hackers".', $requests[1]['body']['title']);

        // Delivered once.
        NtfyServer::reset();
        $this->deliver($ada);
        self::assertEmailCount(1);
        self::assertSame([], NtfyServer::requests());
    }

    public function testCancellationsAreImportant(): void
    {
        $ada = self::createUser();
        $this->configure($ada, ntfy: [NotificationType::TalkChanged]);
        $this->notifier()->send($ada, NotificationType::TalkChanged, ['change' => 'cancelled', 'fields' => []] + self::TALK_PAYLOAD);
        self::entityManager()->flush();

        $this->deliver($ada);

        self::assertSame('Opening Ceremony was cancelled', NtfyServer::requests()[0]['body']['title']);
        self::assertSame(4, NtfyServer::requests()[0]['body']['priority']);
    }

    public function testManyNotificationsAreSummarized(): void
    {
        $ada = self::createUser();
        $this->configure($ada, email: [NotificationType::AddedToGroup], ntfy: [NotificationType::AddedToGroup]);
        for ($i = 1; $i <= 4; ++$i) {
            $this->notifier()->send($ada, NotificationType::AddedToGroup, $this->groupPayload('Group '.$i));
        }
        self::entityManager()->flush();

        $this->deliver($ada);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailSubjectContains($email, '4 new notifications from myFahrplan');
        self::assertEmailHtmlBodyContains($email, 'Group 4');
        self::assertCount(1, NtfyServer::requests());
        self::assertSame('4 new notifications from myFahrplan', NtfyServer::requests()[0]['body']['title']);
        self::assertSame('http://localhost/notifications', NtfyServer::requests()[0]['body']['click']);
    }

    public function testReadNotificationsAreNotDelivered(): void
    {
        $ada = self::createUser();
        $this->configure($ada, ntfy: [NotificationType::AddedToGroup]);
        $this->notifier()->send($ada, NotificationType::AddedToGroup, $this->groupPayload());
        self::entityManager()->flush();
        self::getContainer()->get(NotificationRepository::class)->markAllRead($ada, new \DateTimeImmutable());
        self::entityManager()->clear();

        $this->deliver($ada);

        self::assertSame([], NtfyServer::requests());
    }

    public function testFailingChannelDoesNotStopTheOthers(): void
    {
        $ada = self::createUser();
        $this->configure($ada, email: [NotificationType::AddedToGroup], ntfy: [NotificationType::AddedToGroup]);
        $notification = $this->notifier()->send($ada, NotificationType::AddedToGroup, $this->groupPayload());
        self::entityManager()->flush();
        NtfyServer::failWith(500);

        $this->deliver($ada);

        self::assertCount(1, NtfyServer::requests());
        self::assertEmailCount(1);
        self::assertNotNull($notification->getDeliveredAt());
    }

    public function testChangedNotificationsAreDeliveredAgain(): void
    {
        $ada = self::createUser();
        $this->configure($ada, ntfy: [NotificationType::TalkChanged]);
        $this->notifier()->sendOrUpdate($ada, NotificationType::TalkChanged, 'talk:1', static fn (): array => self::TALK_PAYLOAD);
        self::entityManager()->flush();
        $this->deliver($ada);

        $this->notifier()->sendOrUpdate($ada, NotificationType::TalkChanged, 'talk:1', static fn (?array $unread): array => ['change' => 'cancelled'] + ($unread ?? []));
        self::entityManager()->flush();
        $this->deliver($ada);

        self::assertCount(1, self::entityManager()->getRepository(Notification::class)->findAll());
        self::assertSame(['Opening Ceremony changed', 'Opening Ceremony was cancelled'], array_map(static fn (array $request): string => $request['body']['title'], NtfyServer::requests()));
    }

    /**
     * @param list<NotificationType> $email
     * @param list<NotificationType> $ntfy
     */
    private function configure(User $user, array $email = [], array $ntfy = [], ?string $token = null): void
    {
        $settings = new NotificationSettings($user);
        $settings->setTypes(NotificationChannel::Email, $email);
        $settings->setTypes(NotificationChannel::Ntfy, $ntfy);
        $settings->setNtfy('https://ntfy.example.org/mfp-ada', $token);
        self::entityManager()->persist($settings);
        self::entityManager()->flush();
    }

    private function deliver(User $user): void
    {
        self::getContainer()->get(DeliverNotificationsHandler::class)(new DeliverNotifications($user->getId()->toRfc4122()));
    }

    /**
     * @return array<string, mixed>
     */
    private function groupPayload(string $name = 'Hackers'): array
    {
        return ['group' => ['id' => '0193a000-0000-7000-8000-000000000001', 'name' => $name]];
    }

    private function notifier(): Notifier
    {
        return self::getContainer()->get(Notifier::class);
    }

    private function transport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }
}
