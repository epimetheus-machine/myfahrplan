<?php

namespace App\Entity;

/**
 * Where notifications are delivered besides the app itself.
 */
enum NotificationChannel: string
{
    case Email = 'email';
    case Ntfy = 'ntfy';
}
