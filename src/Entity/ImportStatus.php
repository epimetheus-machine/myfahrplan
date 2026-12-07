<?php

namespace App\Entity;

enum ImportStatus: string
{
    case Running = 'running';
    case Succeeded = 'succeeded';
    /** The schedule has not changed since the last import. */
    case Unchanged = 'unchanged';
    case Failed = 'failed';
}
