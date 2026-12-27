<?php

namespace Database\Seeders;

use App\Models\Shop;
use App\Models\Zone;
use Illuminate\Database\Seeder;

/**
 * Demo shops, mirroring the sample data of the app. Zones are created by DemoUsersSeeder.
 * Shops without a lease are Available; the status of leased ones is refreshed once leases exist.
 */
class DemoShopsSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DemoUsersSeeder::class);

        $zones = Zone::pluck('id', 'slug');

        // [zone slug, code, block, floor, area m², monthly rent (FCFA), status, min months, amenities]
        $shops = [
            ['central-plaza', 'A-01', 'Block A', 'Ground Floor', 48, 450000, 'paid', null, ['Corner Glass Frontage', '3-Phase Power', 'AC Pre-wired']],
            ['central-plaza', 'A-02', 'Block A', 'Ground Floor', 36, 350000, 'overdue', null, ['Main Atrium Entry', 'Fiber Optic Ready', 'Security Shutter']],
            ['central-plaza', 'A-03', 'Block A', 'Ground Floor', 32, 320000, 'paid', null, ['Water & Drainage', 'Terrace Spillout', 'High Footfall']],
            ['central-plaza', 'A-04', 'Block A', 'Ground Floor', 42, 400000, 'due_soon', null, ['Display Vitrine', 'AC Included', 'Private Storage']],
            ['central-plaza', 'A-05', 'Block A', 'Ground Floor', 38, 360000, 'available', null, ['Double Glass Door', 'Freshly Painted', 'Fiber Ready']],
            ['central-plaza', 'A-06', 'Block A', 'Ground Floor', 54, 520000, 'paid', null, ['Reinforced Vault Area', '24/7 CCTV Feed', 'Corner Unit']],
            ['central-plaza', 'A-07', 'Block A', '1st Floor', 40, 340000, 'overdue', null, ['Escalator Facing', 'LED Track Lighting', 'Storage Mezzanine']],
            ['central-plaza', 'A-08', 'Block A', '1st Floor', 34, 290000, 'paid', null, ['Climate Controlled', 'Water Point', 'Wide Corridor']],
            ['central-plaza', 'A-09', 'Block A', '1st Floor', 28, 240000, 'available', null, ['Atrium Balcony View', 'Fiber Ready', 'Smart Meter']],
            ['central-plaza', 'A-10', 'Block A', '1st Floor', 44, 375000, 'paid', null, ['High Ceiling', 'Built-in Shelving', 'Fiber Optic']],
            ['central-plaza', 'A-11', 'Block A', '1st Floor', 30, 260000, 'due_soon', null, ['Heavy Power Circuit', 'Elevator Access', 'Loading Dock Access']],
            ['central-plaza', 'A-12', 'Block A', '1st Floor', 50, 430000, 'available', null, ['Panoramic Windows', 'Dual Entry', 'Private Restroom']],
            ['akwa-gallery', 'B-104', 'Block B', '1st Floor · Gallery Wing', 52, 480000, 'paid', null, ['Flagship Vitrine', 'VIP Fitting Lounge', 'Central AC']],
            ['akwa-gallery', 'B-105', 'Block B', '1st Floor · Gallery Wing', 38, 360000, 'due_soon', null, ['Adjoining Unit Access', 'Track Spotlights', 'Stockroom']],
            ['akwa-gallery', 'B-01', 'Block B', 'Ground Floor', 60, 580000, 'paid', null, ['Boulevard Street Front', 'Exhaust Hood Ready', 'Outdoor Seating']],
            ['akwa-gallery', 'B-02', 'Block B', 'Ground Floor', 45, 440000, 'overdue', null, ['Glass Corner', 'Marble Flooring', 'Smart Meter']],
            ['akwa-gallery', 'B-03', 'Block B', 'Ground Floor', 35, 340000, 'paid', null, ['Natural Skylight', 'Water Point', 'Wide Display']],
            ['akwa-gallery', 'B-04', 'Block B', 'Ground Floor', 42, 410000, 'overdue', null, ['Main Entrance View', 'High Ceiling 4m', 'Fiber Optic']],
            ['akwa-gallery', 'B-05', 'Block B', 'Ground Floor', 30, 310000, 'available', null, ['Boutique Layout', 'Glass Partition', 'AC Ready']],
            ['akwa-gallery', 'B-06', 'Block B', 'Ground Floor', 48, 460000, 'paid', null, ['Showroom Grade', '3-Phase Power', 'Direct Parking Access']],
            ['akwa-gallery', 'B-07', 'Block B', '1st Floor', 34, 325000, 'paid', null, ['Quiet Wing', 'Central AC', 'Fiber Ready']],
            ['akwa-gallery', 'B-08', 'Block B', '1st Floor', 26, 250000, 'available', null, ['Compact Kiosk', 'Glass Front', 'Smart Power']],
            ['akwa-gallery', 'B-09', 'Block B', '1st Floor', 40, 380000, 'due_soon', null, ['Lounge Corner', 'Water Line', 'Balcony Terrace']],
            ['akwa-gallery', 'B-10', 'Block B', '1st Floor', 46, 420000, 'paid', null, ['Climate Controlled', 'Corner Visibility', 'Security Shutter']],
            ['akwa-gallery', 'B-106', 'Block B', '1st Floor', 40, 390000, 'paid', 3, ['Glass Frontage', 'Smart Meter']],
            ['akwa-gallery', 'B-107', 'Block B', '1st Floor', 32, 310000, 'paid', 3, ['Glass Frontage', 'Smart Meter']],
            ['akwa-gallery', 'B-108', 'Block B', '2nd Floor', 55, 520000, 'paid', 3, ['Glass Frontage', 'Smart Meter']],
            ['central-plaza', 'A-13', 'Block A', 'Ground Floor', 38, 380000, 'paid', 3, ['Glass Frontage', 'Smart Meter']],
        ];

        foreach ($shops as [$zone, $code, $block, $floor, $area, $rent, $status, $minMonths, $amenities]) {
            Shop::updateOrCreate(['code' => $code], [
                'zone_id' => $zones[$zone], 'block' => $block, 'floor' => $floor, 'area_sqm' => $area,
                'monthly_rent' => $rent, 'status' => $status, 'min_months' => $minMonths, 'amenities' => $amenities,
            ]);
        }
    }
}
