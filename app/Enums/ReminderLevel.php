<?php

namespace App\Enums;

enum ReminderLevel: string
{
    case Friendly = 'Friendly';
    case Firm = 'Firm';
    case FinalNotice = 'Final notice';
}
