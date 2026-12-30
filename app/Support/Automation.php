<?php

namespace App\Support;

use App\Enums\ReminderLevel;
use App\Models\Setting;
use App\Services\InvoiceGenerator;

/** The switches of automatic invoicing and automatic reminders, as saved by an administrator (or their defaults). */
class Automation
{
    /** @return array{auto: bool, dueInDays: int} */
    public static function billing(): array
    {
        return self::merge(['auto' => true, 'dueInDays' => InvoiceGenerator::GRACE_DAYS], 'billing');
    }

    /**
     * Days late at which each level starts, and the texts an administrator rewrote (level => text; the others
     * keep the built-in text, in the tenant's language).
     *
     * @return array{auto: bool, friendlyAfter: int, firmAfter: int, finalAfter: int, templates: array<string, string>}
     */
    public static function reminders(): array
    {
        return self::merge(['auto' => true, 'friendlyAfter' => 1, 'firmAfter' => 7, 'finalAfter' => 15, 'templates' => []], 'reminders');
    }

    public static function levelFor(int $daysLate): ReminderLevel
    {
        $s = self::reminders();

        return match (true) {
            $daysLate >= $s['finalAfter'] => ReminderLevel::FinalNotice,
            $daysLate >= $s['firmAfter'] => ReminderLevel::Firm,
            default => ReminderLevel::Friendly,
        };
    }

    /**
     * @template T of array<string, mixed>
     *
     * @param  T  $defaults
     * @return T
     */
    private static function merge(array $defaults, string $key): array
    {
        return array_replace($defaults, array_intersect_key((array) Setting::get($key, []), $defaults));
    }
}
