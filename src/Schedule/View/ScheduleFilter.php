<?php

namespace App\Schedule\View;

use App\Entity\ConferencePerson;
use App\Entity\MarkLevel;
use App\Entity\TalkMark;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Uid\Uuid;

/**
 * Which talks of a schedule are shown, read from the query string. Invalid
 * values are ignored.
 *
 * All filters can be combined on the schedule's main tab. The other tabs show a
 * fixed selection instead: NOW, and the mark NEW or the room NO_ROOM when
 * nothing else is chosen. Whose talks are shown, all, the user's or their
 * groups', is a filter that NOW has as well.
 *
 * How the talks are shown is up to ScheduleSettings.
 */
final readonly class ScheduleFilter
{
    public const string MARKED = 'marked';
    public const string UNMARKED = 'unmarked';
    /** Whose talks: those the user or fellow group members marked and shared. Also a mark value in old links. */
    public const string GROUPS = 'groups';
    /** The group value for the marks of all fellow group members. */
    public const string GROUP_ALL = 'all';
    /** Talks of the user's favorite speakers. */
    public const string FAVORITES = 'favorites';
    /** Talks the user watched, at the venue or as a recording. */
    public const string WATCHED = 'watched';
    /** Talks the user hasn't watched yet. */
    public const string UNWATCHED = 'unwatched';
    /** Talks added since the user last reviewed the new talks. */
    public const string NEW = 'new';
    /** The day value for the talks running now and starting in the next hours. */
    public const string NOW = 'now';
    /** The most hours ahead the now view can show: a week. */
    public const int MAX_HOURS = 168;
    /** The room value for the talks without a room, e.g. not placed yet. */
    public const string NO_ROOM = 'none';
    /** Whose talks: everyone's. */
    public const string ALL = 'all';
    /** The tabs besides NOW and NEW: the schedule, and the talks without a room. */
    public const string TAB_SCHEDULE = 'schedule';
    public const string TAB_NO_ROOM = 'no_room';
    /** The filters by the user's own marks. */
    private const array OWN_MARKS = [self::MARKED, self::UNMARKED, MarkLevel::Attending->value, MarkLevel::Maybe->value, MarkLevel::WatchLater->value];

    public function __construct(
        /** Conference day, Y-m-d, or NOW; null for all days. */
        public ?string $day = null,
        /** Room id, or NO_ROOM. */
        public ?string $room = null,
        public ?string $track = null,
        /** A MarkLevel value, MARKED, UNMARKED, WATCHED, UNWATCHED, FAVORITES or NEW. */
        public ?string $mark = null,
        public ?string $tag = null,
        /** Searched in title, subtitle, speakers, track, abstract and description. */
        public ?string $query = null,
        /** With NOW: the talks starting in this many hours are shown, besides the running ones. */
        public int $hours = 1,
        /** Language code as in the schedule, lowercase. */
        public ?string $language = null,
        /** The marks fellow group members shared: GROUP_ALL, or the id of one of them. */
        public ?string $group = null,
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
        $group = $value('group') ?? (self::GROUPS === $mark ? self::GROUP_ALL : null);
        $markValues = [self::MARKED, self::UNMARKED, self::WATCHED, self::UNWATCHED, self::FAVORITES, self::NEW, ...array_map(static fn (MarkLevel $level): string => $level->value, MarkLevel::cases())];

        $validDay = null !== $day && (self::NOW === $day || 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $day));
        $hours = filter_var($query->get('hours'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_HOURS]]);

        $filter = new self(
            day: $validDay ? $day : null,
            room: null !== $room && (self::NO_ROOM === $room || Uuid::isValid($room)) ? $room : null,
            track: $value('track'),
            mark: \in_array($mark, $markValues, true) ? $mark : null,
            tag: $value('tag'),
            query: $value('q'),
            hours: \is_int($hours) ? $hours : 1,
            language: null !== ($language = $value('language', 20)) ? mb_strtolower($language) : null,
            group: null !== $group && (self::GROUP_ALL === $group || Uuid::isValid($group)) ? $group : null,
        );

        // Now only has the choice of whose talks: a filter from the URL would apply unseen.
        return $filter->isNow() ? $filter->withOnlyWhose() : $filter;
    }

    private function withOnlyWhose(): self
    {
        $whose = $this->whoseQuery();

        return new self(day: $this->day, mark: $whose['mark'] ?? null, hours: $this->hours, group: $whose['group'] ?? null);
    }

    /**
     * The selected tab: NOW, NEW, TAB_NO_ROOM or TAB_SCHEDULE.
     */
    public function tab(): string
    {
        return match (true) {
            $this->isNow() => self::NOW,
            ['mark' => self::NEW] === $this->toQuery() => self::NEW,
            ['room' => self::NO_ROOM] === $this->toQuery() => self::TAB_NO_ROOM,
            default => self::TAB_SCHEDULE,
        };
    }

    /**
     * The query parameters for a tab. The schedule and NOW keep whose talks
     * are shown, and no other filter.
     *
     * @return array<string, string>
     */
    public function toQueryForTab(string $tab): array
    {
        return match ($tab) {
            self::NOW => ['day' => self::NOW] + $this->whoseQuery(),
            self::NEW => ['mark' => self::NEW],
            self::TAB_NO_ROOM => ['room' => self::NO_ROOM],
            default => $this->whoseQuery(),
        };
    }

    /**
     * The filters chosen on the schedule's main tab, as query parameters; none on the others.
     *
     * @return array<string, string>
     */
    public function active(): array
    {
        return self::TAB_SCHEDULE === $this->tab() ? $this->toQuery() : [];
    }

    /**
     * The query parameters without one of the filters.
     *
     * @return array<string, string>
     */
    public function toQueryWithout(string $name): array
    {
        return array_diff_key($this->toQuery(), [$name => true]);
    }

    /**
     * Whether this is the schedule as it opens, except for whose talks are
     * shown: then the page starts at the current time.
     */
    public function isPlainSchedule(): bool
    {
        return self::TAB_SCHEDULE === $this->tab() && $this->toQuery() === $this->whoseQuery();
    }

    /**
     * @return array<string, string>
     */
    private function whoseQuery(): array
    {
        return match ($this->whose()) {
            self::MARKED => ['mark' => self::MARKED],
            self::GROUPS => ['group' => $this->group ?? self::GROUP_ALL],
            default => [],
        };
    }

    /**
     * Whose talks are chosen: MARKED, GROUPS or ALL.
     */
    public function whose(): string
    {
        return match (true) {
            $this->isOwnMark() => self::MARKED,
            null !== $this->group => self::GROUPS,
            default => self::ALL,
        };
    }

    /**
     * The query parameters for the talks of someone else, with the same other
     * filters.
     *
     * @return array<string, string>
     */
    public function toQueryForWhose(string $whose): array
    {
        $filters = array_diff_key($this->toQuery(), ['group' => true] + ($this->isOwnMark() ? ['mark' => true] : []));

        return match ($whose) {
            self::MARKED => ['mark' => self::MARKED] + $filters,
            self::GROUPS => ['group' => self::GROUP_ALL] + $filters,
            default => $filters,
        };
    }

    /**
     * Whether only talks the user marked are shown, all or those of a level.
     */
    private function isOwnMark(): bool
    {
        return self::UNMARKED !== $this->mark && \in_array($this->mark, self::OWN_MARKS, true);
    }

    /**
     * Whether the talks running now and coming up next are shown.
     */
    public function isNow(): bool
    {
        return self::NOW === $this->day;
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
        return null === $this->room && null === $this->mark && null === $this->group && null === $this->query;
    }

    /**
     * Whether the main stages choice applies: not to a chosen room, nor to
     * the user's own and their groups' talks, which never hide behind it, nor to the new
     * talks, which are all to be reviewed.
     */
    public function isMainStagesApplicable(): bool
    {
        $ownTalks = null !== $this->mark && !\in_array($this->mark, [self::UNMARKED, self::UNWATCHED, self::FAVORITES], true);

        return null === $this->room && null === $this->group && !$ownTalks;
    }

    /**
     * Whether the talk is one of those chosen; with NOW, whatever its time.
     */
    public function matches(ScheduleRow $row): bool
    {
        $talk = $row->talk;

        if (null !== $this->day && !$this->isNow() && $talk->getDay()->format('Y-m-d') !== $this->day) {
            return false;
        }
        if ($this->isNoRoom()) {
            if (null !== $talk->getRoom()) {
                return false;
            }
        } elseif (null !== $this->room && $talk->getRoom()?->getId()->toRfc4122() !== $this->room) {
            return false;
        }
        if (null !== $this->track && $talk->getTrack() !== $this->track) {
            return false;
        }
        if (null !== $this->language && mb_strtolower($talk->getLanguage() ?? '') !== $this->language) {
            return false;
        }
        if (null !== $this->tag && !\in_array($this->tag, $row->tags, true)) {
            return false;
        }

        $match = match ($this->mark) {
            null => true,
            self::MARKED => null !== $row->mark,
            self::UNMARKED => null === $row->mark,
            self::WATCHED => null !== $row->watch,
            self::UNWATCHED => null === $row->watch,
            self::FAVORITES => $row->favoriteSpeaker,
            self::NEW => $row->new,
            default => $row->mark?->getLevel()->value === $this->mark,
        };
        if (!$match || !$this->matchesGroup($row)) {
            return false;
        }

        if (null !== $this->query) {
            $haystack = implode("\n", [
                $talk->getTitle(),
                $talk->getSubtitle() ?? '',
                $talk->getTrack() ?? '',
                $talk->getAbstract() ?? '',
                $talk->getDescription() ?? '',
                ...array_map(static fn (ConferencePerson $person): string => $person->getName(), $talk->getPersons()),
            ]);

            return false !== mb_stripos($haystack, $this->query);
        }

        return true;
    }

    /**
     * Whether the chosen group members marked the talk. All of them include the
     * user, unless the user's own marks are filtered as well: it is about the others then.
     */
    private function matchesGroup(ScheduleRow $row): bool
    {
        return match ($this->group) {
            null => true,
            self::GROUP_ALL => [] !== $row->groupMarks || (null !== $row->mark && !\in_array($this->mark, self::OWN_MARKS, true)),
            default => array_any($row->groupMarks, fn (TalkMark $mark): bool => $mark->getUser()->getId()->toRfc4122() === $this->group),
        };
    }

    /**
     * The filters as query parameters, e.g. for links that keep them.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter([
            'day' => $this->day,
            'room' => $this->room,
            'track' => $this->track,
            'language' => $this->language,
            'mark' => $this->mark,
            'group' => $this->group,
            'tag' => $this->tag,
            'q' => $this->query,
            'hours' => $this->isNow() && $this->hours > 1 ? (string) $this->hours : null,
        ], static fn (?string $value): bool => null !== $value);
    }
}
