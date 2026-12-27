<?php

namespace App\Enums;

enum OpType: string
{
    case Repair = 'Repair';
    case Maintenance = 'Maintenance';
    case Cleaning = 'Cleaning';
    case Inspection = 'Inspection';
    case MoveIn = 'Move-in';
    case MoveOut = 'Move-out';
    case Security = 'Security';
}
