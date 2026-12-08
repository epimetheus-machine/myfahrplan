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
    /** Talks that fellow group members marked and shared. */
    public const string GROUPS = 'groups';
    /** Talks of the user's favorite speakers. */
    public const string FAVORITES = 'favorites';

    public function __construct(
        /** Conference day, Y-m-d. */
        public ?string $day = null,
        /** Room id. */
        public ?string $room = null,
        public ?string $track = null,
        /** A MarkLevel value, MARKED, UNMARKED, GROUPS or FAVORITES. */
        public ?string $mark = null,
        public ?string $tag = null,
        /** Searched in title, subtitle, speakers and track. */
        public ?string $query = null,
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
        $markValues = [self::MARKED, self::UNMARKED, self::GROUPS, self::FAVORITES, ...array_map(static fn (MarkLevel $level): string => $level->value, MarkLevel::cases())];

        return new self(
            day: null !== $day && 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) ? $day : null,
            room: null !== $room && Uuid::isValid($room) ? $room : null,
            track: $value('track'),
            mark: \in_array($mark, $markValues, true) ? $mark : null,
            tag: $value('tag'),
            query: $value('q'),
        );
    }

    public function isActive(): bool
    {
        return null !== $this->day || null !== $this->room || null !== $this->track || null !== $this->mark || null !== $this->tag || null !== $this->query;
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
            'mark' => $this->mark,
            'tag' => $this->tag,
            'q' => $this->query,
        ], static fn (?string $value): bool => null !== $value);
    }
}
