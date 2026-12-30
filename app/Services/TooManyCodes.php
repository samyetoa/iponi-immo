<?php

namespace App\Services;

use RuntimeException;

/** The account was texted too many sign-in codes this hour. */
class TooManyCodes extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('Too many sign-in codes sent to this account.');
    }

    /** "Try again in N minutes", rounded up. */
    public function minutes(): int
    {
        return max(1, (int) ceil($this->retryAfter / 60));
    }
}
