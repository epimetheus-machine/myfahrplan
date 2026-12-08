<?php

namespace App\Speaker;

use App\Entity\Conference;
use App\Entity\ConferencePerson;
use App\Entity\SpeakerIdentity;
use App\Entity\SpeakerMatchSuggestion;
use App\Notification\SpeakerNotifier;
use App\Repository\ConferencePersonRepository;
use App\Repository\SpeakerIdentityRepository;
use App\Repository\SpeakerMatchSuggestionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Links imported persons to speaker identities across conferences.
 *
 * In order of confidence, a person is linked to the identity of a person in
 * another conference with
 *  1. the same person guid, or
 *  2. the same person ID in a schedule from the same server.
 * Otherwise the person gets a new identity. If other identities have the same
 * name, that is only stored as a suggestion for the admin: a wrong merge is
 * worse than a missed one.
 *
 * Users who favorited a speaker are told when the speaker is linked to a
 * person in another conference.
 */
final readonly class SpeakerLinker
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ConferencePersonRepository $persons,
        private SpeakerIdentityRepository $identities,
        private SpeakerMatchSuggestionRepository $suggestions,
        private SpeakerNotifier $notifier,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Links the persons that have no identity yet, of one conference or of all.
     *
     * @return int the number of linked persons
     */
    public function link(?Conference $conference = null): int
    {
        $connection = $this->entityManager->getConnection();
        $ownTransaction = !$connection->isTransactionActive();
        if ($ownTransaction) {
            $this->entityManager->beginTransaction();
        }

        try {
            // Imports of different conferences link against each other's persons.
            $connection->executeStatement("SELECT pg_advisory_xact_lock(hashtext('myfahrplan.speaker-linking'))");
            $count = $this->linkUnlinked($conference);
            if ($ownTransaction) {
                $this->entityManager->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction) {
                $this->entityManager->rollback();
            }

            throw $e;
        }

        return $count;
    }

    private function linkUnlinked(?Conference $conference): int
    {
        $byConference = [];
        foreach ($this->persons->findUnlinked($conference) as $person) {
            $byConference[$person->getConference()->getId()->toRfc4122()][] = $person;
        }

        $count = 0;
        $appearances = [];
        // Oldest conference first, so later ones find the persons linked before.
        foreach ($byConference as $persons) {
            $newIdentities = [];
            foreach ($persons as $person) {
                $identity = $this->findMatch($person);
                if (null === $identity) {
                    $identity = new SpeakerIdentity($person->getName(), $this->clock->now());
                    $this->entityManager->persist($identity);
                    $newIdentities[] = [$person, $identity];
                } else {
                    if ($identity->getName() !== $person->getName()) {
                        // The most recent conference has the most current name.
                        $identity->setName($person->getName());
                    }
                    $appearances[$identity->getId()->toRfc4122().':'.$person->getConference()->getId()->toRfc4122()] = [$identity, $person->getConference()];
                }
                $person->setSpeakerIdentity($identity);
                ++$count;
            }
            $this->entityManager->flush();

            foreach ($newIdentities as [$person, $identity]) {
                $this->suggestNameMatches($person, $identity);
            }
            $this->entityManager->flush();
        }

        foreach ($appearances as [$identity, $conference]) {
            $this->notifier->notify($identity, $conference);
        }
        $this->entityManager->flush();

        return $count;
    }

    private function findMatch(ConferencePerson $person): ?SpeakerIdentity
    {
        $guid = $person->getGuid();
        if (null !== $guid) {
            foreach ($this->persons->findLinkedByGuid($guid, $person->getConference()) as $other) {
                return $other->getSpeakerIdentity();
            }
        }

        $sourceId = $person->getSourceId();
        $source = self::source($person->getConference());
        if (null !== $sourceId && null !== $source) {
            foreach ($this->persons->findLinkedBySourceId($sourceId, $person->getConference()) as $other) {
                if ($source === self::source($other->getConference())) {
                    return $other->getSpeakerIdentity();
                }
            }
        }

        return null;
    }

    private function suggestNameMatches(ConferencePerson $person, SpeakerIdentity $identity): void
    {
        foreach ($this->identities->findSameName($identity) as $candidate) {
            if (!$this->suggestions->exists($person, $candidate)) {
                $this->entityManager->persist(new SpeakerMatchSuggestion($person, $candidate, SpeakerMatchSuggestion::REASON_NAME, $this->clock->now()));
            }
        }
    }

    /**
     * The server a schedule comes from: person IDs are unique per server
     * (one frab or pretalx instance).
     */
    private static function source(Conference $conference): ?string
    {
        $host = parse_url($conference->getScheduleUrl(), \PHP_URL_HOST);

        return \is_string($host) && '' !== $host ? mb_strtolower($host) : null;
    }
}
