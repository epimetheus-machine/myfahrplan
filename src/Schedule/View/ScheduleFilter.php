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
 * The parameters name the selected tab and narrow it down. A day, NOW or
 * UPCOMING is a tab. Without one, all days are shown: a mark of TAB_MARKS, the
 * marks of the user's groups or the room NO_ROOM is then a tab of its own, and
 * else it is the tab for all talks. Everything else is a filter within the tab,
 * which the links to the other tabs keep.
 *
 * How the talks are shown is up to ScheduleSettings.
 */
final readonly class ScheduleFilter
{
    public const string MARKED = 'marked';
    public const string UNMARKED = 'unmarked';
    /** The tab of the talks the user marked, or fellow group members marked and shared. Also a mark value in old links. */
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
    /** The day value for the talks that haven't started yet. */
    public const string UPCOMING = 'upcoming';
    /** The most hours ahead the now view can show: a week. */
    public const int MAX_HOURS = 168;
    /** The room value for the talks without a room, e.g. not placed yet. */
    public const string NO_ROOM = 'none';
    /** The tabs besides the days, NOW, UPCOMING, TAB_MARKS and GROUPS: all talks, and those without a room. */
    public const string TAB_ALL = 'all';
    public const string TAB_NO_ROOM = 'no_room';
    /** The marks with a tab of their own, across all days. */
    public const array TAB_MARKS = [self::MARKED, self::NEW];
    /** The filters by the user's own marks. */
    private const array OWN_MARKS = [self::MARKED, self::UNMARKED, MarkLevel::Attending->value, MarkLevel::Maybe->value, MarkLevel::WatchLater->value];

    public function __construct(
        /** Conference day, Y-m-d, NOW or UPCOMING; null for all days. */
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

        $validDay = null !== $day && (\in_array($day, [self::NOW, self::UPCOMING], true) || 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $day));
        $hours = filter_var($query->get('hours'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_HOURS]]);

        return new self(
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
    }

    /**
     * The selected tab: a day (Y-m-d), NOW, UPCOMING, one of TAB_MARKS, GROUPS, TAB_NO_ROOM or TAB_ALL.
     */
    public function tab(): string
    {
        return match (true) {
            null !== $this->day => $this->day,
            \in_array($this->mark, self::TAB_MARKS, true) => $this->mark,
            null !== $this->group => self::GROUPS,
            $this->isNoRoom() => self::TAB_NO_ROOM,
            default => self::TAB_ALL,
        };
    }

    /**
     * The query parameters that select a tab.
     *
     * @return array<string, string>
     */
    private static function tabQuery(string $tab): array
    {
        return match (true) {
            self::TAB_ALL === $tab => [],
            self::TAB_NO_ROOM === $tab => ['room' => self::NO_ROOM],
            self::GROUPS === $tab => ['group' => self::GROUP_ALL],
            \in_array($tab, self::TAB_MARKS, true) => ['mark' => $tab],
            default => ['day' => $tab],
        };
    }

    /**
     * The selected tab without the filters within it, as query parameters.
     *
     * @return array<string, string>
     */
    public function toTabQuery(): array
    {
        return self::tabQuery($this->tab());
    }

    /**
     * Whether the selected tab is narrowed down.
     */
    public function isActive(): bool
    {
        return [] !== $this->withinTab();
    }

    /**
     * The query parameters of the filters within the selected tab.
     *
     * @return array<string, string>
     */
    private function withinTab(): array
    {
        return array_diff_key(array_diff_assoc($this->toQuery(), $this->toTabQuery()), ['hours' => true]);
    }

    /**
     * The query parameters for another tab, with the same filters within it.
     *
     * @return array<string, string>
     */
    public function toQueryForTab(string $tab): array
    {
        $filters = $this->withinTab();
        // Filters of a day that are tabs of their own without one: they would
        // select that tab instead.
        if (\in_array($tab, [self::TAB_ALL, self::TAB_NO_ROOM, self::GROUPS], true) && \in_array($this->mark, self::TAB_MARKS, true)) {
            unset($filters['mark']);
        }
        if (\in_array($tab, [self::TAB_ALL, self::TAB_NO_ROOM], true) && $this->isNoRoom()) {
            unset($filters['room']);
        }
        // A group member is chosen within the group's marks or a day, not for the other tabs.
        if (\in_array($tab, [self::TAB_ALL, self::TAB_NO_ROOM, ...self::TAB_MARKS], true)) {
            unset($filters['group']);
        }

        return self::GROUPS === $tab ? $filters + self::tabQuery($tab) : self::tabQuery($tab) + $filters;
    }

    /**
     * Whether the filters within the tab go beyond the marks of the user, their
     * groups or a single member, which the tabs and the bar at the bottom of
     * small screens choose.
     */
    public function isDetailed(): bool
    {
        return !\in_array($this->withinTab(), [[], ['mark' => self::MARKED], ['group' => $this->group]], true);
    }

    /**
     * On small screens, two choices replace the tabs: when, at the top, and
     * whose marks, at the bottom. When: a day, NOW, UPCOMING, NEW, TAB_NO_ROOM
     * or TAB_ALL.
     */
    public function time(): string
    {
        return $this->day ?? match (true) {
            self::NEW === $this->mark => self::NEW,
            $this->isNoRoom() => self::TAB_NO_ROOM,
            default => self::TAB_ALL,
        };
    }

    /**
     * The query parameters for another time, with the same marks and filters.
     *
     * @return array<string, string>
     */
    public function toQueryForTime(string $time): array
    {
        $marks = array_intersect_key($this->toQuery(), ['mark' => true, 'group' => true]);
        if (self::NEW === $this->mark) {
            unset($marks['mark']);
        }

        return $this->toQueryForTab($time) + $marks;
    }

    /**
     * Whose marks are chosen, at any time: MARKED, GROUPS or TAB_ALL.
     */
    public function whose(): string
    {
        return match (true) {
            $this->isOwnMark() => self::MARKED,
            null !== $this->group => self::GROUPS,
            default => self::TAB_ALL,
        };
    }

    /**
     * The query parameters for the marks of someone else, at the same time and
     * with the same filters.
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
     * Whether only the talks that haven't started yet are shown.
     */
    public function isUpcoming(): bool
    {
        return self::UPCOMING === $this->day;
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
     * Whether the talks in rooms the user hid stay out: not with a chosen
     * room, in a group's marks or in a search, which ask for them. Talks the
     * user stored something about are always shown (see ScheduleViewBuilder),
     * so neither for the user's own talks.
     */
    public function isHiddenRoomsApplicable(): bool
    {
        return null === $this->room && null === $this->group && null === $this->query && !$this->isOwnMark() && self::WATCHED !== $this->mark;
    }

    /**
     * Whether the talk is one of those chosen; with NOW or UPCOMING, whatever its time.
     */
    public function matches(ScheduleRow $row): bool
    {
        $talk = $row->talk;

        if (null !== $this->day && !$this->isNow() && !$this->isUpcoming() && $talk->getDay()->format('Y-m-d') !== $this->day) {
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
