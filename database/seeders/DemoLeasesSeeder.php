<?php

namespace Database\Seeders;

use App\Models\Lease;
use App\Models\Shop;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Demo leases (needs the shops and tenants seeders). Their invoices, payments and receipts come from DemoPaymentsSeeder.
 */
class DemoLeasesSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([DemoShopsSeeder::class, DemoTenantsSeeder::class]);

        // Subscriptions start on different days of different years (2023 to 2026), so each one reaches its renewal on
        // another date and the invoices, late payments and reminders of the demo never line up.
        // [shop code, tenant slug, monthly rent, billing cycle, start, end, security deposit]
        $leases = [
            ['B-104', 'ten-maison-elegance', 480000, 'Monthly', '2024-02-12', '2027-02-11', 960000],
            ['B-105', 'ten-maison-elegance', 360000, 'Monthly', '2025-06-20', '2027-06-19', 720000],
            ['B-106', 'ten-maison-elegance', 390000, 'Monthly', '2026-02-05', '2028-02-04', 780000],
            ['B-107', 'ten-maison-elegance', 310000, 'Monthly', '2026-03-18', '2028-03-17', 620000],
            ['B-108', 'ten-maison-elegance', 520000, 'Quarterly', '2026-04-09', '2028-04-08', 1040000],
            ['A-01', 'ten-atelier-lumiere', 450000, 'Quarterly', '2023-09-04', '2027-09-03', 900000],
            ['B-06', 'ten-atelier-lumiere', 460000, 'Monthly', '2025-10-20', '2027-10-19', 920000],
            ['A-13', 'ten-atelier-lumiere', 380000, 'Monthly', '2026-05-27', '2028-05-26', 760000],
            ['A-02', 'ten-techhub', 350000, 'Monthly', '2025-03-17', '2027-03-16', 700000],
            ['A-03', 'ten-kiosk-cafe', 320000, 'Monthly', '2025-06-09', '2027-06-08', 640000],
            ['B-09', 'ten-kiosk-cafe', 380000, 'Monthly', '2026-01-08', '2028-01-07', 760000],
            ['A-04', 'ten-optique-royale', 400000, 'Monthly', '2025-11-24', '2027-11-23', 800000],
            ['B-07', 'ten-optique-royale', 325000, 'Monthly', '2024-11-02', '2027-11-01', 650000],
            ['B-02', 'ten-savana-parfums', 440000, 'Monthly', '2024-10-15', '2027-10-14', 880000],
            ['A-06', 'ten-bijoux-or', 520000, 'Yearly', '2024-07-01', '2028-06-30', 1040000],
            ['A-07', 'ten-cuir-prestige', 340000, 'Monthly', '2025-05-14', '2027-05-13', 680000],
            ['A-08', 'ten-pharma-express', 290000, 'Monthly', '2025-04-28', '2027-04-27', 580000],
            ['B-10', 'ten-pharma-express', 420000, 'Monthly', '2025-01-30', '2027-01-29', 840000],
            ['B-03', 'ten-studio-flora', 340000, 'Monthly', '2025-08-06', '2027-08-05', 680000],
            ['A-10', 'ten-librairie-nova', 375000, 'Monthly', '2026-12-01', '2028-11-30', 750000],
            ['B-04', 'ten-mode-urbaine', 410000, 'Monthly', '2026-12-03', '2027-12-02', 820000],
            ['B-01', 'ten-boulangerie-dor', 580000, 'Quarterly', '2023-01-05', '2028-01-04', 1160000],
            ['A-11', 'ten-digi-print', 260000, 'Monthly', '2025-07-10', '2027-07-09', 520000],
        ];

        foreach ($leases as [$code, $tenant, $rent, $cycle, $start, $end, $deposit]) {
            Lease::updateOrCreate(
                ['shop_id' => Shop::where('code', $code)->value('id'), 'tenant_id' => Tenant::where('slug', $tenant)->value('id')],
                ['monthly_rent' => $rent, 'billing_cycle' => $cycle, 'start_date' => $start, 'end_date' => $end, 'security_deposit' => $deposit, 'status' => 'Active', 'activity' => self::ACTIVITIES[$tenant] ?? 'Retail'],
            );
        }
    }

    /** Business run in the shops of each demo tenant. */
    public const ACTIVITIES = [
        'ten-maison-elegance' => 'Fashion & clothing',
        'ten-atelier-lumiere' => 'Art & decoration',
        'ten-techhub' => 'Phones & electronics',
        'ten-kiosk-cafe' => 'Café & snacks',
        'ten-optique-royale' => 'Optical shop',
        'ten-savana-parfums' => 'Perfumes & cosmetics',
        'ten-bijoux-or' => 'Jewellery',
        'ten-cuir-prestige' => 'Leather goods & shoes',
        'ten-pharma-express' => 'Pharmacy',
        'ten-studio-flora' => 'Florist',
        'ten-librairie-nova' => 'Bookshop & stationery',
        'ten-mode-urbaine' => 'Streetwear',
        'ten-boulangerie-dor' => 'Bakery & pastry',
        'ten-digi-print' => 'Printing & copy shop',
    ];
}
