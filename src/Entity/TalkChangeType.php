<?php

namespace App\Entity;

enum TalkChangeType: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Cancelled = 'cancelled';
    case Reactivated = 'reactivated';
}
