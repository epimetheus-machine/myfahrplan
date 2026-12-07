<?php

namespace App\Entity;

/**
 * Who can see a mark or comment besides its author. Stored from the start, so
 * it can later be mapped to groups and ActivityPub addressing.
 */
enum Visibility: string
{
    case Private = 'private';
    /** Members of all groups the author belongs to. */
    case Groups = 'groups';
}
