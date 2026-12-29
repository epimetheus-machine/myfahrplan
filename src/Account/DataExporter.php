<?php

namespace App\Account;

use App\Entity\Conference;
use App\Entity\GroupMembership;
use App\Entity\HiddenRoom;
use App\Entity\Notification;
use App\Entity\ScheduleSeen;
use App\Entity\SpeakerFavorite;
use App\Entity\Talk;
use App\Entity\TalkComment;
use App\Entity\TalkMark;
use App\Entity\TalkTag;
use App\Entity\TalkWatch;
use App\Entity\User;
use App\Entity\UserAvatar;
use App\Entity\WatchKind;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Everything a user has stored, as a JSON-serializable array.
 *
 * Talks are referenced by their guid (stable across imports and instances)
 * plus enough context to read the export on its own. Secrets (password and
 * calendar token hashes) are left out.
 */
final readonly class DataExporter
{
    public const string FORMAT = 'myfahrplan-export';
    public const int VERSION = 1;

    private const array TALK_JOINS = ['e.talk' => 't', 't.conference' => 'c'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function export(User $user): array
    {
        $avatar = $user->hasAvatar() ? $this->entityManager->find(UserAvatar::class, $user->getId()) : null;

        return [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'exportedAt' => self::date($this->clock->now()),
            'account' => [
                'email' => $user->getEmail(),
                'displayName' => $user->getDisplayName(),
                'roles' => $user->getRoles(),
                'createdAt' => self::date($user->getCreatedAt()),
                'lastLoginAt' => self::date($user->getLastLoginAt()),
                'defaultVisibility' => $user->getDefaultVisibility()->value,
                'calendarFeed' => $user->hasCalendarFeed(),
                'avatar' => null === $avatar ? null : 'data:image/webp;base64,'.base64_encode($avatar->getImage()),
            ],
            'groups' => array_map(static fn (GroupMembership $membership): array => [
                'name' => $membership->getGroup()->getName(),
                'conferences' => array_values(array_map(static fn (Conference $conference): string => $conference->getSlug(), $membership->getGroup()->getConferences()->toArray())),
                'joinedAt' => self::date($membership->getCreatedAt()),
            ], $this->findByUser(GroupMembership::class, $user, ['e.group' => 'g'], 'e.createdAt')),
            'marks' => array_map(static fn (TalkMark $mark): array => [
                'talk' => self::talk($mark->getTalk()),
                'level' => $mark->getLevel()->value,
                'visibility' => $mark->getVisibility()->value,
                'createdAt' => self::date($mark->getCreatedAt()),
                'updatedAt' => self::date($mark->getUpdatedAt()),
            ], $this->findByUser(TalkMark::class, $user, self::TALK_JOINS, 't.startsAt')),
            'watched' => array_map(static fn (TalkWatch $watch): array => [
                'talk' => self::talk($watch->getTalk()),
                'venueAt' => self::date($watch->getWatchedAt(WatchKind::Venue)),
                'recordingAt' => self::date($watch->getWatchedAt(WatchKind::Recording)),
            ], $this->findByUser(TalkWatch::class, $user, self::TALK_JOINS, 't.startsAt')),
            'notes' => array_map(static fn (TalkComment $comment): array => [
                'talk' => self::talk($comment->getTalk()),
                'body' => $comment->getBody(),
                'visibility' => $comment->getVisibility()->value,
                'createdAt' => self::date($comment->getCreatedAt()),
                'editedAt' => self::date($comment->getEditedAt()),
            ], $this->findByUser(TalkComment::class, $user, self::TALK_JOINS, 'e.createdAt')),
            'tags' => array_map(static fn (TalkTag $tag): array => [
                'talk' => self::talk($tag->getTalk()),
                'label' => $tag->getLabel(),
                'createdAt' => self::date($tag->getCreatedAt()),
            ], $this->findByUser(TalkTag::class, $user, self::TALK_JOINS, 'e.createdAt')),
            'favoriteSpeakers' => array_map(static fn (SpeakerFavorite $favorite): array => [
                'name' => $favorite->getSpeakerIdentity()->getName(),
                'createdAt' => self::date($favorite->getCreatedAt()),
            ], $this->findByUser(SpeakerFavorite::class, $user, ['e.speakerIdentity' => 's'], 'e.createdAt')),
            'seenSchedules' => array_map(static fn (ScheduleSeen $seen): array => [
                'conference' => ['slug' => $seen->getConference()->getSlug(), 'title' => $seen->getConference()->getTitle()],
                'seenAt' => self::date($seen->getSeenAt()),
            ], $this->findByUser(ScheduleSeen::class, $user, ['e.conference' => 'c'], 'e.seenAt')),
            'hiddenRooms' => array_map(static fn (HiddenRoom $hidden): array => [
                'conference' => ['slug' => $hidden->getRoom()->getConference()->getSlug(), 'title' => $hidden->getRoom()->getConference()->getTitle()],
                'room' => $hidden->getRoom()->getName(),
                'createdAt' => self::date($hidden->getCreatedAt()),
            ], $this->findByUser(HiddenRoom::class, $user, ['e.room' => 'r', 'r.conference' => 'c'], 'r.position')),
            'notifications' => array_map(static fn (Notification $notification): array => [
                'type' => $notification->getType()->value,
                'payload' => $notification->getPayload(),
                'createdAt' => self::date($notification->getCreatedAt()),
                'readAt' => self::date($notification->getReadAt()),
            ], $this->findByUser(Notification::class, $user, [], 'e.createdAt')),
        ];
    }

    /**
     * @template T of object
     *
     * @param class-string<T>       $class
     * @param array<string, string> $joins associations to fetch: path => alias, the entity is "e"
     *
     * @return list<T>
     */
    private function findByUser(string $class, User $user, array $joins, string $orderBy): array
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('e')
            ->from($class, 'e')
            ->where('e.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->orderBy($orderBy)
            ->addOrderBy('e.id');

        foreach ($joins as $path => $alias) {
            $queryBuilder->join($path, $alias)->addSelect($alias);
        }

        /* @var list<T> */
        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * @return array<string, mixed>
     */
    private static function talk(Talk $talk): array
    {
        $conference = $talk->getConference();

        return [
            'guid' => $talk->getGuid()->toRfc4122(),
            'title' => $talk->getTitle(),
            'startsAt' => self::date($talk->getStartsAt()),
            'cancelled' => $talk->isCancelled(),
            'conference' => ['slug' => $conference->getSlug(), 'title' => $conference->getTitle()],
        ];
    }

    private static function date(?\DateTimeImmutable $date): ?string
    {
        return $date?->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
    }
}
