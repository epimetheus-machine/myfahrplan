<?php

namespace App\Message;

/**
 * Imports a conference's schedule in the background, if it is due.
 */
final readonly class ImportSchedule
{
    public function __construct(
        public string $conferenceId,
    ) {
    }
}
