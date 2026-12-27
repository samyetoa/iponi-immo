<?php

namespace App\Enums;

enum ShopStatus: string
{
    case Paid = 'paid';
    case DueSoon = 'due_soon';
    case Overdue = 'overdue';
    case Available = 'available';
}
