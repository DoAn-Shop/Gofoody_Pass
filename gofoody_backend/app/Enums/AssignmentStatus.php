<?php

namespace App\Enums;

enum AssignmentStatus: string
{
    use HasLabel;

    case Active = 'active';
    case Completed = 'completed';
    case Failed = 'failed';
    case Reassigned = 'reassigned';
}
