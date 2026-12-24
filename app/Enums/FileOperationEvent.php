<?php

declare(strict_types=1);

namespace App\Enums;

enum FileOperationEvent: string
{
    case Status = 'status';
    case Completed = 'completed';
    case Failed = 'failed';
    case Heartbeat = 'heartbeat';
}
