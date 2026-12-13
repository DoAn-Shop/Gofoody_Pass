<?php

namespace App\Enums;

enum MinigameAttemptStatus: string
{
    use HasLabel;

    case InProgress = 'in_progress';
    case Won = 'won';
    case Lost = 'lost';
    case Expired = 'expired';
}
