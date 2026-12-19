<?php

namespace App\Schedule\View;

use App\Entity\MarkLevel;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Uid\Uuid;

/**
 * The filters of the schedule view, read from the query string. Invalid
 * values are ignored.
 */
final readonly class ScheduleFilter
{
    public const string MARKED = 'marked';
    public const string UNMARKED = 'unmarked';
    /** Talks the user marked, or fellow group members marked and shared. */
    public const string GROUPS = 'groups';
    /** Talks of the user's favorite speakers. */
    public const string FAVORITES = 'favorites';
    /** Talks the user watched, at the venue or as a recording. */
    public const string WATCHED = 'watched';
    /** Talks the user hasn't watched yet. */
    public const string UNWATCHED = 'unwatched';
    /** Talks added since the user last reviewed the new talks. */
    public const string NEW = 'new';
    /** The day value for all days, in place of the default day. */
    public const string ALL_DAYS = 'all';
    /** The day value for the talks running now and starting in the next hours. */
    public const string NOW = 'now';
    /** The most hours ahead the now view can show: a week. */
    public const int MAX_HOURS = 168;
    /** Values of the stages parameter: only the main stages, or all rooms. */
    public const string STAGES_MAIN = 'main';
    public const string STAGES_ALL = 'all';
    /** The room value for the talks without a room, e.g. not placed yet. */
    public const string NO_ROOM = 'none';

    public function __construct(
        /** Conference day, Y-m-d, or NOW; null for all days. */
        public ?string $day = null,
        /** Room id, or NO_ROOM. */
        public ?string $room = null,
        public ?string $track = null,
        /** A MarkLevel value, MARKED, UNMARKED, WATCHED, UNWATCHED, GROUPS, FAVORITES or NEW. */
        public ?string $mark = null,
        public ?string $tag = null,
        /** Searched in title, subtitle, speakers, track, abstract and description. */
        public ?string $query = null,
        /** Whether the query chose the day (or all days), so no default day applies. */
        public bool $dayChosen = false,
        /**
         * Only talks on the main stages, if the conference has some; null
         * if not chosen, for the remembered or default choice.
         */
        public ?bool $mainStages = null,
        /** With NOW: the talks starting in this many hours are shown, besides the running ones. */
        public int $hours = 1,
        /** Language code as in the schedule, lowercase. */
        public ?string $language = null,
    ) {
    }

    /**
     * @param InputBag<string> $query
     */
    public static function fromQuery(InputBag $query): self
    {
        $value = static function (string $name, int $maxLength = 200) use ($query): ?string {
            $value = $query->get($name);

            return \is_string($value) && '' !== trim($value) ? mb_substr(trim($value), 0, $maxLength) : null;
        };

        $day = $value('day');
        $room = $value('room');
        $mark = $value('mark');
        $markValues = [self::MARKED, self::UNMARKED, self::WATCHED, self::UNWATCHED, self::GROUPS, self::FAVORITES, self::NEW, ...array_map(static fn (MarkLevel $level): string => $level->value, MarkLevel::cases())];

        $validDay = null !== $day && (self::NOW === $day || 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $day));
        $hours = filter_var($query->get('hours'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_HOURS]]);

        return new self(
            day: $validDay ? $day : null,
            room: null !== $room && (self::NO_ROOM === $room || Uuid::isValid($room)) ? $room : null,
            track: $value('track'),
            mark: \in_array($mark, $markValues, true) ? $mark : null,
            tag: $value('tag'),
            query: $value('q'),
            // An invalid day is ignored like any other value.
            dayChosen: $validDay || self::ALL_DAYS === $day,
            mainStages: match ($value('stages')) {
                self::STAGES_MAIN => true,
                self::STAGES_ALL => false,
                default => null,
            },
            hours: \is_int($hours) ? $hours : 1,
            language: null !== ($language = $value('language', 20)) ? mb_strtolower($language) : null,
        );
    }

    /**
     * Whether a filter other than the day is set: the day has its own tabs.
     */
    public function isActive(): bool
    {
        return null !== $this->room || null !== $this->track || null !== $this->language || null !== $this->mark || null !== $this->tag || null !== $this->query;
    }

    /**
     * Whether the talks running now and coming up next are shown.
     */
    public function isNow(): bool
    {
        return self::NOW === $this->day;
    }

    /**
     * The filter for the given day, unless the query chose one.
     */
    public function withDefaultDay(string $day): self
    {
        return $this->dayChosen ? $this : new self($day, $this->room, $this->track, $this->mark, $this->tag, $this->query, mainStages: $this->mainStages, language: $this->language);
    }

    /**
     * The filter with the given main stages choice, unless the query chose one.
     */
    public function withDefaultMainStages(bool $mainStages): self
    {
        return null !== $this->mainStages ? $this : new self($this->day, $this->room, $this->track, $this->mark, $this->tag, $this->query, $this->dayChosen, $mainStages, $this->hours, $this->language);
    }

    /**
     * Whether only the talks without a room are shown.
     */
    public function isNoRoom(): bool
    {
        return self::NO_ROOM === $this->room;
    }

    /**
     * Whether talks without a room stay out, where they have a tab of their
     * own: unless a room, a mark filter or a search is chosen.
     */
    public function hidesTalksWithoutRoom(): bool
    {
        return null === $this->room && null === $this->mark && null === $this->query;
    }

    /**
     * Whether the main stages choice applies: not to a chosen room, nor to
     * the user's own talks, which never hide behind it, nor to the new
     * talks, which are all to be reviewed.
     */
    public function isMainStagesApplicable(): bool
    {
        $ownTalks = null !== $this->mark && !\in_array($this->mark, [self::UNMARKED, self::UNWATCHED, self::FAVORITES], true);

        return null === $this->room && !$ownTalks;
    }

    /**
     * Whether only talks on the main stages are shown.
     */
    public function narrowsToMainStages(): bool
    {
        return true === $this->mainStages && $this->isMainStagesApplicable();
    }

    /**
     * The filters as query parameters, e.g. for links that keep them.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter([
            'day' => $this->day ?? ($this->dayChosen ? self::ALL_DAYS : null),
            'room' => $this->room,
            'track' => $this->track,
            'language' => $this->language,
            'mark' => $this->mark,
            'tag' => $this->tag,
            'q' => $this->query,
            'stages' => null === $this->mainStages ? null : ($this->mainStages ? self::STAGES_MAIN : self::STAGES_ALL),
            'hours' => $this->isNow() && $this->hours > 1 ? (string) $this->hours : null,
        ], static fn (?string $value): bool => null !== $value);
    }
}
