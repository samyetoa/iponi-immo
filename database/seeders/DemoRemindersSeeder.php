<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Demo reminders. They are produced together with the invoices and payments, by replaying the scheduler day by day
 * (see DemoPaymentsSeeder): an SMS for each invoice, then one reminder every 14 days to whoever still owes money,
 * for the sum of everything they owe. This class only exists so the reminders can be seeded by name.
 */
class DemoRemindersSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DemoPaymentsSeeder::class);
    }
}
