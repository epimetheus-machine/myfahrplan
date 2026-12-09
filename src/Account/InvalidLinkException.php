<?php

namespace App\Account;

/**
 * A verification or password reset link is invalid, expired or already used.
 */
final class InvalidLinkException extends \RuntimeException
{
}
