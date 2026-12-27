<?php

namespace App\Enums;

enum BillingCycle: string
{
    case Monthly = 'Monthly';
    case Quarterly = 'Quarterly';
    case Yearly = 'Yearly';

    /** Months of rent covered by one invoice of this cycle. */
    public function months(): int
    {
        return match ($this) {
            self::Monthly => 1,
            self::Quarterly => 3,
            self::Yearly => 12,
        };
    }
}
