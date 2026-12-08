<?php

namespace App\Notification;

use App\Entity\Conference;
use App\Entity\NotificationType;
use App\Entity\SpeakerIdentity;
use App\Entity\Talk;
use App\Entity\User;
use App\Repository\SpeakerFavoriteRepository;
use App\Repository\TalkRepository;
use Psr\Clock\ClockInterface;

/**
 * Tells users when one of their favorite speakers appears at a conference:
 * a newly imported one, or one that the speaker was merged into.
 *
 * Users hear about each speaker and conference once, and only while the
 * speaker still has an upcoming talk there.
 */
final readonly class SpeakerNotifier
{
    private const int MAX_TALKS = 5;

    public function __construct(
        private SpeakerFavoriteRepository $favorites,
        private TalkRepository $talks,
        private Notifier $notifier,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Callers flush.
     *
     * @param list<User>|null $users the users to tell; null for everyone who favorited the speaker
     */
    public function notify(SpeakerIdentity $speaker, Conference $conference, ?array $users = null): void
    {
        $users ??= array_map(static fn ($favorite): User => $favorite->getUser(), $this->favorites->findBySpeakerIdentity($speaker));
        if ([] === $users) {
            return;
        }

        $now = $this->clock->now();
        $talks = array_values(array_filter(
            $this->talks->findBySpeakerIdentity($speaker),
            static fn (Talk $talk): bool => $talk->getConference()->getId()->equals($conference->getId()) && !$talk->isCancelled(),
        ));
        $upcoming = array_filter($talks, static fn (Talk $talk): bool => $talk->getEndsAt() >= $now);
        if ([] === $upcoming) {
            return;
        }

        $payload = [
            'speaker' => ['id' => $speaker->getId()->toRfc4122(), 'name' => $speaker->getName()],
            'conference' => [
                'slug' => $conference->getSlug(),
                'title' => $conference->getTitle(),
                'startDate' => $conference->getStartDate()?->format('Y-m-d'),
                'endDate' => $conference->getEndDate()?->format('Y-m-d'),
            ],
            'talks' => array_map(
                static fn (Talk $talk): array => ['guid' => $talk->getGuid()->toRfc4122(), 'title' => $talk->getTitle()],
                \array_slice($talks, 0, self::MAX_TALKS),
            ),
            'moreTalks' => max(0, \count($talks) - self::MAX_TALKS),
        ];
        $subject = \sprintf('speaker:%s:%s', $speaker->getId()->toRfc4122(), $conference->getId()->toRfc4122());

        foreach ($users as $user) {
            $this->notifier->sendOnce($user, NotificationType::SpeakerAppears, $payload, $subject);
        }
    }

    /**
     * The conferences a speaker appears at, by id.
     *
     * @return array<string, Conference>
     */
    public function conferences(SpeakerIdentity $speaker): array
    {
        $conferences = [];
        foreach ($this->talks->findBySpeakerIdentity($speaker) as $talk) {
            $conferences[$talk->getConference()->getId()->toRfc4122()] = $talk->getConference();
        }

        return $conferences;
    }
}
