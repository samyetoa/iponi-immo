<?php

namespace App\Enums;

enum IssueStatus: string
{
    case Open = 'Open';
    case InProgress = 'In progress';
    case Resolved = 'Resolved';
}
