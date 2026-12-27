<?php

namespace App\Enums;

enum OpStatus: string
{
    case Open = 'Open';
    case Scheduled = 'Scheduled';
    case InProgress = 'In progress';
    case Done = 'Done';
}
