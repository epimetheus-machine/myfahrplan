<?php

namespace App\Notification;

use App\Entity\MarkLevel;
use App\Entity\NotificationType;
use App\Entity\ScheduleImport;
use App\Entity\Talk;
use App\Entity\TalkChange;
use App\Entity\TalkChangeType;
use App\Repository\TalkMarkRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Tells users when a talk they plan to attend changed or was cancelled.
 *
 * Only changes that matter for attending are reported: title, time, duration,
 * room and speakers. Further changes to a talk while the notification is
 * unread are combined into it.
 */
final readonly class TalkChangeNotifier
{
    /** Talk fields worth a notification, in the order they are shown. */
    public const array FIELDS = ['title', 'start', 'duration', 'room', 'persons'];

    /** Marks whose users are notified. */
    private const array LEVELS = [MarkLevel::Attending, MarkLevel::Maybe];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TalkMarkRepository $marks,
        private Notifier $notifier,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Notifies about the changes recorded by an import. Callers flush.
     */
    public function notify(ScheduleImport $import): void
    {
        $now = $this->clock->now();
        $changes = [];
        foreach ($this->findChanges($import) as $change) {
            $talk = $change->getTalk();
            // Past talks do not matter any more; a talk moved from the past
            // into the future does.
            if ($talk->getEndsAt() < $now) {
                continue;
            }
            $fields = array_intersect_key($change->getFields(), array_flip(self::FIELDS));
            if (TalkChangeType::Updated === $change->getType() && [] === $fields) {
                continue;
            }
            $changes[$talk->getId()->toRfc4122()] = [$change, $fields];
        }

        if ([] === $changes) {
            return;
        }

        $talks = array_values(array_map(static fn (array $entry): Talk => $entry[0]->getTalk(), $changes));
        foreach ($this->marks->findByTalksAndLevels($talks, self::LEVELS) as $mark) {
            [$change, $fields] = $changes[$mark->getTalk()->getId()->toRfc4122()];
            $this->notifier->sendOrUpdate(
                $mark->getUser(),
                NotificationType::TalkChanged,
                'talk:'.$mark->getTalk()->getId()->toRfc4122(),
                static fn (?array $unread): ?array => self::payload($change, $fields, $unread),
            );
        }
    }

    /**
     * @return list<TalkChange>
     */
    private function findChanges(ScheduleImport $import): array
    {
        /* @var list<TalkChange> */
        return $this->entityManager->createQueryBuilder()
            ->select('c', 't', 'conference')
            ->from(TalkChange::class, 'c')
            ->join('c.talk', 't')
            ->join('t.conference', 'conference')
            ->where('c.import = :import')
            ->andWhere('c.type IN (:types)')
            ->setParameter('import', $import->getId(), 'uuid')
            ->setParameter('types', [TalkChangeType::Updated->value, TalkChangeType::Cancelled->value, TalkChangeType::Reactivated->value])
            ->getQuery()
            ->getResult();
    }

    /**
     * Combines the change with the unread notification about the talk, if any.
     *
     * @param array<string, array{old: mixed, new: mixed}|null> $fields
     * @param array<string, mixed>|null                         $unread
     *
     * @return array<string, mixed>|null null if the changes cancel each other out
     */
    private static function payload(TalkChange $change, array $fields, ?array $unread): ?array
    {
        $type = $change->getType()->value;
        if (null !== $unread) {
            /** @var array<string, array{old: mixed, new: mixed}> $previous */
            $previous = \is_array($unread['fields'] ?? null) ? $unread['fields'] : [];
            foreach ($fields as $field => $values) {
                if (null !== $values && isset($previous[$field])) {
                    $values['old'] = $previous[$field]['old'];
                }
                $previous[$field] = $values;
            }
            $fields = array_filter($previous, static fn (?array $values): bool => null !== $values && $values['old'] !== $values['new']);

            $before = \is_string($unread['change'] ?? null) ? $unread['change'] : TalkChangeType::Updated->value;
            $type = match ($change->getType()) {
                TalkChangeType::Cancelled => TalkChangeType::Cancelled->value,
                // Cancelled and back again while unread: only the other changes are news.
                TalkChangeType::Reactivated => TalkChangeType::Cancelled->value === $before ? TalkChangeType::Updated->value : $type,
                default => $before,
            };
        }

        if (TalkChangeType::Updated->value === $type && [] === $fields) {
            return null;
        }

        $talk = $change->getTalk();
        $conference = $talk->getConference();

        // Fields in a fixed order, so combined notifications read the same.
        $ordered = [];
        foreach (self::FIELDS as $field) {
            if (isset($fields[$field])) {
                $ordered[$field] = $fields[$field];
            }
        }

        return [
            'change' => $type,
            'fields' => $ordered,
            'talk' => ['guid' => $talk->getGuid()->toRfc4122(), 'title' => $talk->getTitle()],
            'conference' => ['slug' => $conference->getSlug(), 'title' => $conference->getTitle(), 'timeZone' => $conference->getTimeZone()],
        ];
    }
}
