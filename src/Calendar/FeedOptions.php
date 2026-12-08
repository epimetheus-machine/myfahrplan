<?php

namespace App\Calendar;

use App\Entity\MarkLevel;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * What a calendar feed contains, read from its query string, e.g.
 * `?level=attending,maybe&conference=excamp26&alarm=15`.
 */
final readonly class FeedOptions
{
    public const array DEFAULT_LEVELS = [MarkLevel::Attending, MarkLevel::Maybe];
    public const int MAX_ALARM_MINUTES = 1440;

    /**
     * @param list<MarkLevel> $levels      included mark levels
     * @param list<string>    $conferences conference slugs; empty for all
     * @param int|null        $alarm       minutes before the start for a reminder
     */
    public function __construct(
        public array $levels = self::DEFAULT_LEVELS,
        public array $conferences = [],
        public ?int $alarm = null,
    ) {
    }

    /**
     * @param InputBag<string> $query
     */
    public static function fromQuery(InputBag $query): self
    {
        $levels = [];
        foreach (self::list($query->getString('level')) as $value) {
            $level = MarkLevel::tryFrom($value);
            if (null !== $level && !\in_array($level, $levels, true)) {
                $levels[] = $level;
            }
        }

        $conferences = array_values(array_unique(array_filter(
            self::list($query->getString('conference')),
            static fn (string $slug): bool => 1 === preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug),
        )));

        $alarm = filter_var($query->getString('alarm'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::MAX_ALARM_MINUTES]]);

        return new self(
            [] === $levels ? self::DEFAULT_LEVELS : $levels,
            $conferences,
            false === $alarm ? null : $alarm,
        );
    }

    /**
     * @return list<string>
     */
    private static function list(string $value): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', mb_strtolower($value))), static fn (string $item): bool => '' !== $item));
    }
}
