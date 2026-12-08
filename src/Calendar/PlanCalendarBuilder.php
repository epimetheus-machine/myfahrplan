<?php

namespace App\Calendar;

use App\Entity\ConferencePerson;
use App\Entity\MarkLevel;
use App\Entity\TalkMark;
use App\Entity\User;
use App\Repository\TalkMarkRepository;
use App\Repository\TalkTagRepository;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Builds the iCalendar document with the talks a user marked.
 */
final readonly class PlanCalendarBuilder
{
    public function __construct(
        private TalkMarkRepository $marks,
        private TalkTagRepository $tags,
        private UrlGeneratorInterface $urlGenerator,
        private TranslatorInterface $translator,
    ) {
    }

    public function build(User $user, FeedOptions $options): string
    {
        $marks = $this->marks->findForCalendar($user, $options->levels, $options->conferences);
        $tags = $this->tags->findLabelsByUserAndConference($user, null);

        $calendar = new VCalendar([
            'PRODID' => '-//myFahrplan//Plan//EN',
            'X-WR-CALNAME' => $this->calendarName($marks, $options),
            'X-PUBLISHED-TTL' => 'PT1H',
        ]);
        $calendar->add('REFRESH-INTERVAL', 'PT1H', ['VALUE' => 'DURATION']);

        foreach ($marks as $mark) {
            $this->addEvent($calendar, $mark, $tags[$mark->getTalk()->getId()->toRfc4122()] ?? [], $options);
        }

        return $calendar->serialize();
    }

    /**
     * @param list<string> $tags
     */
    private function addEvent(VCalendar $calendar, TalkMark $mark, array $tags, FeedOptions $options): void
    {
        $talk = $mark->getTalk();
        $conference = $talk->getConference();
        $utc = new \DateTimeZone('UTC');
        $url = $this->urlGenerator->generate('app_talk', ['slug' => $conference->getSlug(), 'guid' => $talk->getGuid()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL);
        $modified = max($talk->getUpdatedAt(), $mark->getUpdatedAt())->setTimezone($utc);

        /** @var VEvent $event */
        $event = $calendar->add('VEVENT', [
            // The guid stays the same across imports, so calendar apps update the entry.
            'UID' => $talk->getGuid()->toRfc4122(),
            'DTSTAMP' => $modified,
            'LAST-MODIFIED' => $modified,
            'SEQUENCE' => $talk->getSequence(),
            'DTSTART' => $talk->getStartsAt()->setTimezone($utc),
            'DTEND' => $talk->getEndsAt()->setTimezone($utc),
            'SUMMARY' => $talk->getTitle(),
            'STATUS' => match (true) {
                $talk->isCancelled() => 'CANCELLED',
                MarkLevel::Maybe === $mark->getLevel() => 'TENTATIVE',
                default => 'CONFIRMED',
            },
            // Talks to watch later do not block time in the calendar.
            'TRANSP' => MarkLevel::WatchLater === $mark->getLevel() ? 'TRANSPARENT' : 'OPAQUE',
            'URL' => $url,
            'DESCRIPTION' => $this->description($mark, $url),
        ]);

        $room = $talk->getRoom();
        if (null !== $room) {
            $event->add('LOCATION', null === $conference->getAcronym() ? $room->getName() : \sprintf('%s (%s)', $room->getName(), $conference->getAcronym()));
        }

        $categories = array_values(array_filter([$talk->getTrack(), ...$tags], static fn (?string $value): bool => null !== $value && '' !== $value));
        if ([] !== $categories) {
            $event->add('CATEGORIES', $categories);
        }

        if (null !== $options->alarm && !$talk->isCancelled()) {
            $event->add('VALARM', [
                'ACTION' => 'DISPLAY',
                'TRIGGER' => 0 === $options->alarm ? 'PT0S' : \sprintf('-PT%dM', $options->alarm),
                'DESCRIPTION' => $talk->getTitle(),
            ]);
        }
    }

    private function description(TalkMark $mark, string $url): string
    {
        $talk = $mark->getTalk();
        $persons = implode(', ', array_map(static fn (ConferencePerson $person): string => $person->getName(), $talk->getPersons()));

        $parts = [
            $talk->getSubtitle(),
            '' === $persons ? null : $this->translator->trans('calendar.speakers', ['speakers' => $persons]),
            $this->translator->trans('calendar.mark', ['level' => $mark->getLevel()->value]),
            $talk->getAbstract(),
            $url,
        ];

        return implode("\n\n", array_filter($parts, static fn (?string $part): bool => null !== $part && '' !== trim($part)));
    }

    /**
     * @param list<TalkMark> $marks
     */
    private function calendarName(array $marks, FeedOptions $options): string
    {
        if (1 === \count($options->conferences) && [] !== $marks) {
            return $this->translator->trans('calendar.name_conference', ['conference' => $marks[0]->getTalk()->getConference()->getTitle()]);
        }

        return $this->translator->trans('calendar.name');
    }
}
