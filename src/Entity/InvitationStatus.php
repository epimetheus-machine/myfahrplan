<?php

namespace App\Entity;

enum InvitationStatus: string
{
    case Open = 'open';
    case Used = 'used';
    case Expired = 'expired';
    case Revoked = 'revoked';
}
