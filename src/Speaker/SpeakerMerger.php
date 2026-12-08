<?php

namespace App\Speaker;

use App\Entity\Conference;
use App\Entity\SpeakerIdentity;
use App\Entity\SpeakerMatchSuggestion;
use App\Entity\SuggestionStatus;
use App\Entity\User;
use App\Notification\SpeakerNotifier;
use App\Repository\ConferencePersonRepository;
use App\Repository\SpeakerFavoriteRepository;
use App\Repository\SpeakerMatchSuggestionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Applies the admin's decisions on name-match suggestions.
 */
final readonly class SpeakerMerger
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ConferencePersonRepository $persons,
        private SpeakerFavoriteRepository $favorites,
        private SpeakerMatchSuggestionRepository $suggestions,
        private SpeakerNotifier $notifier,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The person's identity is merged into the suggested one.
     */
    public function accept(SpeakerMatchSuggestion $suggestion): void
    {
        $target = $suggestion->getSpeakerIdentity();
        $source = $suggestion->getConferencePerson()->getSpeakerIdentity();

        $suggestion->decide(SuggestionStatus::Accepted, $this->clock->now());
        if (null === $source) {
            $person = $suggestion->getConferencePerson();
            $known = $this->notifier->conferences($target);
            $person->setSpeakerIdentity($target);
            $this->entityManager->flush();
            if (!isset($known[$person->getConference()->getId()->toRfc4122()])) {
                $this->notifier->notify($target, $person->getConference());
            }
        } elseif (!$source->getId()->equals($target->getId())) {
            $this->merge($source, $target);
        }
        $this->entityManager->flush();
    }

    public function reject(SpeakerMatchSuggestion $suggestion): void
    {
        $suggestion->decide(SuggestionStatus::Rejected, $this->clock->now());
        $this->entityManager->flush();
    }

    /**
     * Moves the persons and favorites of one identity to another and removes
     * it. The users who favorited either are told about the conferences they
     * did not know the speaker from.
     */
    public function merge(SpeakerIdentity $source, SpeakerIdentity $target): void
    {
        $sourceConferences = $this->notifier->conferences($source);
        $targetConferences = $this->notifier->conferences($target);
        $sourceFans = array_map(static fn ($favorite): User => $favorite->getUser(), $this->favorites->findBySpeakerIdentity($source));
        $targetFans = array_map(static fn ($favorite): User => $favorite->getUser(), $this->favorites->findBySpeakerIdentity($target));

        foreach ($this->persons->findBySpeakerIdentity($source) as $person) {
            $person->setSpeakerIdentity($target);
        }

        $followers = [];
        foreach ($this->favorites->findBySpeakerIdentity($target) as $favorite) {
            $followers[$favorite->getUser()->getId()->toRfc4122()] = true;
        }
        foreach ($this->favorites->findBySpeakerIdentity($source) as $favorite) {
            if (isset($followers[$favorite->getUser()->getId()->toRfc4122()])) {
                $this->entityManager->remove($favorite);
            } else {
                $favorite->moveTo($target);
            }
        }

        // Suggestions whose person now belongs to the suggested identity are
        // settled; the others that point to the removed identity are deleted
        // with it.
        foreach ($this->suggestions->findPendingInvolving($target) as $pending) {
            $identity = $pending->getConferencePerson()->getSpeakerIdentity();
            if (null !== $identity && $identity->getId()->equals($target->getId()) && $pending->getSpeakerIdentity()->getId()->equals($target->getId())) {
                $pending->decide(SuggestionStatus::Accepted, $this->clock->now());
            }
        }

        $this->entityManager->flush();
        $this->entityManager->remove($source);
        $this->entityManager->flush();

        $this->notifyNewConferences(array_diff_key($sourceConferences, $targetConferences), $target, $targetFans);
        $this->notifyNewConferences(array_diff_key($targetConferences, $sourceConferences), $target, $sourceFans);
        $this->entityManager->flush();
    }

    /**
     * @param array<string, Conference> $conferences
     * @param list<User>                $users
     */
    private function notifyNewConferences(array $conferences, SpeakerIdentity $speaker, array $users): void
    {
        if ([] === $users) {
            return;
        }
        foreach ($conferences as $conference) {
            $this->notifier->notify($speaker, $conference, $users);
        }
    }
}
