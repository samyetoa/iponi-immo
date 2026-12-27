<?php

namespace App\Enums;

enum LeaseStatus: string
{
    case Active = 'Active';
    case Ended = 'Ended';
}
