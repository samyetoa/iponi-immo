<?php

namespace Database\Seeders;

use App\Models\Shop;
use App\Models\WorkOrder;
use App\Support\OperationChecklists;
use Illuminate\Database\Seeder;

/**
 * Demo shop operations (work orders), mirroring the sample data. Dates are relative to today.
 */
class DemoOperationsSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DemoShopsSeeder::class);

        $shops = Shop::orderBy('id')->pluck('id')->values();

        // [type, title, priority, status, vendor, shop index, cost, days from today]
        $rows = [
            ['Repair', 'Fix water leak under the sink', 'High', 'In progress', 'Hydro Services', 0, 35000, -3],
            ['Maintenance', 'Replace flickering ceiling tubes', 'Medium', 'Scheduled', 'ElectroPro', 1, 18000, 2],
            ['Security', 'Replace jammed shutter lock', 'Urgent', 'Open', null, 2, 25000, -1],
            ['Inspection', 'Quarterly unit inspection', 'Low', 'Scheduled', 'In-house', 3, 0, 6],
            ['Cleaning', 'Deep clean before re-letting', 'Low', 'Done', 'CleanCo', 4, 12000, -9],
            ['Move-out', 'Move-out walkthrough', 'Medium', 'Open', 'In-house', 5, 0, 1],
            ['Repair', 'Patch crack in back wall', 'Medium', 'Done', 'BatiFix', 6, 60000, -15],
        ];

        foreach ($rows as [$type, $title, $priority, $status, $vendor, $i, $cost, $days]) {
            $done = $status === 'Done';
            $order = WorkOrder::updateOrCreate(['shop_id' => $shops[$i % $shops->count()], 'title' => $title], [
                'type' => $type, 'priority' => $priority, 'status' => $status, 'vendor' => $vendor, 'cost' => $cost,
                'scheduled_for' => now()->addDays($days)->toDateString(),
                'completed_at' => $done ? now()->addDays($days)->toDateString() : null,
            ]);

            if (! $order->checklistItems()->exists()) {
                foreach (OperationChecklists::for($type) as $k => $label) {
                    $order->checklistItems()->create(['label' => $label, 'done' => $done || ($k < 1 && $status === 'In progress')]);
                }
            }
        }
    }
}
