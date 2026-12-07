<?php

namespace App\Entity;

enum ImportTrigger: string
{
    /** Started by an admin, in the admin pages or on the console. */
    case Manual = 'manual';
    /** Started by the periodic refresh. */
    case Scheduled = 'scheduled';
}
