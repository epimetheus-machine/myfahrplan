<?php

namespace App\Entity;

enum TalkState: string
{
    case Scheduled = 'scheduled';
    /** The talk is no longer in the schedule. It is kept for the users' marks and calendars. */
    case Cancelled = 'cancelled';
}
