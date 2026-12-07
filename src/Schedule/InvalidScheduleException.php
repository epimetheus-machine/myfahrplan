<?php

namespace App\Schedule;

/**
 * The downloaded file is not a schedule that can be imported. The message is
 * shown to the admin.
 */
final class InvalidScheduleException extends \RuntimeException
{
}
