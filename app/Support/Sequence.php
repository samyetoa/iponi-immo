<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Gap-free counters for invoice and receipt numbers, incremented under a row lock.
 */
class Sequence
{
    /**
     * Take the next value of a named counter for a year (starts at 1).
     */
    public static function next(string $name, ?int $year = null): int
    {
        $year ??= (int) now()->format('Y');

        return DB::transaction(function () use ($name, $year): int {
            $row = DB::table('sequences')->where(['name' => $name, 'year' => $year])->lockForUpdate()->first();

            if ($row === null) {
                DB::table('sequences')->insert([
                    'name' => $name, 'year' => $year, 'next_value' => 2, 'created_at' => now(), 'updated_at' => now(),
                ]);

                return 1;
            }

            DB::table('sequences')->where(['name' => $name, 'year' => $year])
                ->update(['next_value' => $row->next_value + 1, 'updated_at' => now()]);

            return (int) $row->next_value;
        });
    }

    /** e.g. INV-2026-1225 */
    public static function invoiceNumber(?int $year = null): string
    {
        $year ??= (int) now()->format('Y');

        return sprintf('INV-%d-%d', $year, self::next('invoice', $year));
    }

    /** e.g. REC-2026-0842 */
    public static function receiptNumber(?int $year = null): string
    {
        $year ??= (int) now()->format('Y');

        return sprintf('REC-%d-%04d', $year, self::next('receipt', $year));
    }

    /** e.g. COM-2026-0007: one per commission payment record */
    public static function commissionNumber(?int $year = null): string
    {
        $year ??= (int) now()->format('Y');

        return sprintf('COM-%d-%04d', $year, self::next('commission', $year));
    }
}
