<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'Cash';
    case MobileMoney = 'Mobile Money';
    case BankTransfer = 'Bank Transfer';
}
