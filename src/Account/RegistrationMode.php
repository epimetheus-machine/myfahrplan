<?php

namespace App\Account;

/**
 * Who may create an account on this instance (env var REGISTRATION_MODE).
 */
enum RegistrationMode: string
{
    /** Only people with an invitation link from an admin. */
    case Invite = 'invite';
    /** Anyone; invitation links work as well. */
    case Open = 'open';
    /** Nobody; accounts are created with the "app:user:create" command. */
    case Closed = 'closed';

    public function allowsInvitations(): bool
    {
        return self::Closed !== $this;
    }

    public function allowsOpenRegistration(): bool
    {
        return self::Open === $this;
    }
}
