<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Seeder;

/**
 * Demo accounts: 1 administrator, 2 zone managers (Property Managers who collect rent in a zone) and 2 tenants.
 * Passwords are fixed demo values, so never run this seeder in production.
 */
class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);
        $role = fn (string $name): int => Role::where('name', $name)->value('id');

        // --- Administrator
        User::updateOrCreate(['email' => 'admin@boutikflow.cm'], [
            'name' => 'Marc-Antoine Ekoto', 'title' => 'Property Manager', 'phone' => '+237699001122',
            'password' => 'Admin#2026', 'role_id' => $role('Administrator'), 'active' => true, 'email_verified_at' => now(),
        ]);

        // --- Zone managers, each collecting rent in one zone
        $zones = [
            ['slug' => 'central-plaza', 'name' => 'Central Market Plaza', 'location' => 'Bonanjo Commercial District', 'address' => 'Rue Joss, Bonanjo', 'lat' => 4.0469, 'lng' => 9.6945,
                'manager' => ['email' => 'chantal@boutikflow.cm', 'name' => 'Chantal Mbarga', 'title' => 'Leasing Officer', 'phone' => '+237677123456']],
            ['slug' => 'akwa-gallery', 'name' => 'Akwa Commercial Gallery', 'location' => 'Boulevard de la Liberté, Akwa', 'address' => '112 Boulevard de la Liberté, Akwa', 'lat' => 4.0511, 'lng' => 9.7003,
                'manager' => ['email' => 'paul@boutikflow.cm', 'name' => 'Paul Essomba', 'title' => 'Zone Manager', 'phone' => '+237655234567']],
        ];

        foreach ($zones as $z) {
            $m = $z['manager'];
            $manager = User::updateOrCreate(['email' => $m['email']], [
                'name' => $m['name'], 'title' => $m['title'], 'phone' => $m['phone'],
                'password' => 'Manager#2026', 'role_id' => $role('Property Manager'), 'active' => true, 'email_verified_at' => now(),
            ]);

            $zone = Zone::updateOrCreate(['slug' => $z['slug']], [
                'name' => $z['name'], 'location' => $z['location'], 'address' => $z['address'], 'town' => 'Douala',
                'lat' => $z['lat'], 'lng' => $z['lng'], 'manager_id' => $manager->id,
            ]);
            $zone->users()->syncWithoutDetaching([$manager->id]);
        }

        // --- Tenants (each has a login account and a tenant record)
        $tenants = [
            ['email' => 'clarisse@maisonelegance.cm', 'phone' => '+237699412890', 'contact' => 'Clarisse Ndiaye', 'business' => 'Maison Élégance',
                'category' => 'Luxury Apparel & Silk', 'joined' => '2025-01-15', 'initials' => 'ME', 'color' => '#0071E3'],
            ['email' => 'contact@atelierlumiere.cm', 'phone' => '+237677184512', 'contact' => 'Jean-Paul Mbarga', 'business' => 'Atelier Lumière',
                'category' => 'Interior Lighting', 'joined' => '2024-09-01', 'initials' => 'AL', 'color' => '#4F46E5'],
        ];

        foreach ($tenants as $t) {
            $user = User::updateOrCreate(['email' => $t['email']], [
                'name' => $t['contact'], 'phone' => $t['phone'], 'password' => 'Tenant#2026',
                'role_id' => $role('Tenant'), 'active' => true, 'email_verified_at' => now(),
            ]);

            Tenant::updateOrCreate(['user_id' => $user->id], [
                'business_name' => $t['business'], 'contact_name' => $t['contact'], 'category' => $t['category'],
                'joined_date' => $t['joined'], 'avatar_initials' => $t['initials'], 'accent_color' => $t['color'],
            ]);
        }
    }
}
