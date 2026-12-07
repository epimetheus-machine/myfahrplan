<?php

namespace App\Entity;

/**
 * How interested a user is in a talk.
 */
enum MarkLevel: string
{
    case Attending = 'attending';
    case Maybe = 'maybe';
    case WatchLater = 'watch_later';
}
