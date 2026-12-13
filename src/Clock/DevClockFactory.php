<?php

namespace App\Clock;

use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;

/**
 * The clock in development: with APP_NOW set, e.g. "2026-12-28 14:20
 * Europe/Berlin", the app's time stands still at that moment, to try out
 * what depends on it, like the schedule's Now tab, outside a conference.
 */
final class DevClockFactory
{
    public static function create(?string $now): Clock
    {
        return null === $now || '' === trim($now) ? new Clock() : new Clock(new MockClock($now));
    }
}
