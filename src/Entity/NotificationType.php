<?php

namespace App\Entity;

enum NotificationType: string
{
    /** A talk the user marked as attending or maybe changed or was cancelled. */
    case TalkChanged = 'talk_changed';

    /** A favorite speaker has a talk at a conference that is not over yet. */
    case SpeakerAppears = 'speaker_appears';

    /** An admin added the user to a group. */
    case AddedToGroup = 'added_to_group';
}
