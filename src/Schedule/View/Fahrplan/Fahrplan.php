<?php

namespace App\Schedule\View\Fahrplan;

use App\Entity\Room;

/**
 * The schedule as a railway timetable poster: talks are trains, tracks are
 * train categories and rooms are platforms.
 */
final readonly class Fahrplan
{
    /**
     * @param list<FahrplanSection> $sections
     * @param array<string, string> $trackCodes the code of each track, by track
     * @param list<Room>            $platforms  the rooms, platform 1 first
     */
    public function __construct(
        public array $sections,
        public array $trackCodes,
        public array $platforms,
    ) {
    }
}
