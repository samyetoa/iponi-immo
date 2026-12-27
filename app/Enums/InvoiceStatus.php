<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Paid = 'Paid';
    case Partial = 'Partial';
    case DueSoon = 'Due Soon';
    case Overdue = 'Overdue';
}
