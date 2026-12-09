<?php

namespace App\Entity;

/**
 * How a user watched a talk. Both can apply to the same talk.
 */
enum WatchKind: string
{
    /** In the room, at the venue. */
    case Venue = 'venue';
    /** The recording or the stream. */
    case Recording = 'recording';
}
