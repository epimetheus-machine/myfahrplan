<?php

namespace App\Schedule\View\Fahrplan;

use App\Entity\Talk;

final readonly class FahrplanRow
{
    public function __construct(
        public Talk $talk,
        /** The track's code, like "SCI", or "NAT" without a track. */
        public string $trackCode,
        public string $trainNumber,
        public ?int $platform,
        /** Main stage talks are long-distance trains, with a red number. */
        public bool $mainStage,
        /** Short talks are commuter trains: S-Bahn. */
        public bool $short = false,
        /** Long talks are night trains. */
        public bool $nightTrain = false,
        /** Titles of only the letters A to Z, like the ABC of a coach sequence. */
        public bool $lettersOnly = false,
    ) {
    }
}
