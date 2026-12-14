<?php

namespace App\Schedule;

use App\Entity\Conference;
use App\Entity\ConferencePerson;
use App\Entity\Room;
use App\Entity\ScheduleImport;
use App\Entity\Talk;
use App\Entity\TalkChange;
use App\Entity\TalkChangeType;
use App\Repository\TalkRepository;
use App\Schedule\Model\ParsedSchedule;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Applies a parsed schedule to a conference's rooms, persons and talks, and
 * records what changed.
 *
 * Talks missing from the schedule are never deleted, only marked cancelled,
 * so the users' marks, comments and calendar entries stay consistent.
 */
final class ScheduleSynchronizer
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TalkRepository $talks,
    ) {
    }

    /**
     * Must be called inside a transaction; flushes the changes.
     */
    public function synchronize(Conference $conference, ParsedSchedule $schedule, ScheduleImport $import, \DateTimeImmutable $now): void
    {
        // Serialize imports of the same conference (manual and scheduled).
        $this->entityManager->lock($conference, LockMode::PESSIMISTIC_WRITE);

        // Changes are only interesting once users could have seen the talks.
        $recordChanges = null !== $conference->getLastSuccessfulImportAt();

        $conference->updateFromSchedule($schedule->acronym, $schedule->timeZone, $schedule->startDate, $schedule->endDate, $schedule->version);

        // Take the snapshots before persons are updated, so that a renamed
        // speaker counts as a change of their talks.
        $existing = $this->talks->findByConferenceIndexedByGuid($conference);
        $snapshots = array_map(static fn (Talk $talk): array => $talk->snapshot(), $existing);

        $rooms = $this->synchronizeRooms($conference, $schedule, $now);
        $persons = $this->synchronizePersons($conference, $schedule);
        $seen = [];

        foreach ($schedule->talks as $parsed) {
            $guid = $parsed->guid->toRfc4122();
            if (isset($seen[$guid])) {
                continue;
            }
            $seen[$guid] = true;

            $talkPersons = array_map(static fn ($person): ConferencePerson => $persons[$person->key], $parsed->persons);
            $room = null !== $parsed->room ? $rooms[$parsed->room] : null;

            $talk = $existing[$guid] ?? null;
            if (null === $talk) {
                $talk = new Talk($conference, $parsed->guid, $now);
                $talk->update($parsed, $room, $talkPersons);
                $this->entityManager->persist($talk);
                $import->count('created');
                if ($recordChanges) {
                    $this->entityManager->persist(new TalkChange($talk, $import, TalkChangeType::Created, [], $now));
                }

                continue;
            }

            $talk->update($parsed, $room, $talkPersons);
            $fields = TalkChange::diff($snapshots[$guid], $talk->snapshot());

            if ($talk->isCancelled()) {
                $talk->reactivate($now);
                $import->count('reactivated');
                $type = TalkChangeType::Reactivated;
            } elseif ([] !== $fields) {
                $talk->markChanged($now);
                $import->count('updated');
                $type = TalkChangeType::Updated;
            } else {
                $import->count('unchanged');
                continue;
            }

            if ($recordChanges) {
                $this->entityManager->persist(new TalkChange($talk, $import, $type, $fields, $now));
            }
        }

        foreach ($existing as $guid => $talk) {
            if (isset($seen[$guid]) || $talk->isCancelled()) {
                continue;
            }

            $talk->cancel($now);
            $import->count('cancelled');
            if ($recordChanges) {
                $this->entityManager->persist(new TalkChange($talk, $import, TalkChangeType::Cancelled, [], $now));
            }
        }

        $this->entityManager->flush();
    }

    /**
     * @return array<string, Room> by name
     */
    private function synchronizeRooms(Conference $conference, ParsedSchedule $schedule, \DateTimeImmutable $now): array
    {
        $rooms = [];
        foreach ($this->entityManager->getRepository(Room::class)->findBy(['conference' => $conference]) as $room) {
            $rooms[$room->getName()] = $room;
        }

        foreach ($schedule->rooms as $position => $parsed) {
            $room = $rooms[$parsed->name] ?? null;
            if (null === $room) {
                $rooms[$parsed->name] = $room = new Room($conference, $parsed->name, $now);
                $this->entityManager->persist($room);
            }
            $room->update($parsed->guid, $position);
        }

        return $rooms;
    }

    /**
     * @return array<string, ConferencePerson> by source key
     */
    private function synchronizePersons(Conference $conference, ParsedSchedule $schedule): array
    {
        $persons = [];
        foreach ($this->entityManager->getRepository(ConferencePerson::class)->findBy(['conference' => $conference]) as $person) {
            $persons[$person->getSourceKey()] = $person;
        }

        foreach ($schedule->talks as $talk) {
            foreach ($talk->persons as $parsed) {
                $person = $persons[$parsed->key] ?? null;
                if (null === $person) {
                    $persons[$parsed->key] = $person = new ConferencePerson($conference, $parsed->key, $parsed->name);
                    $this->entityManager->persist($person);
                }
                $person->update($parsed->name, $parsed->guid, $parsed->sourceId);
            }
        }

        return $persons;
    }
}
