<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo tenants (a login account plus a tenant record each), mirroring the sample data.
 * Fixed demo password, so never run this seeder in production.
 */
class DemoTenantsSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DemoUsersSeeder::class);
        $role = Role::where('name', 'Tenant')->value('id');

        // [slug, business, contact, phone, email, category, joined, initials, colour]
        $tenants = [
            ['ten-maison-elegance', 'Maison Élégance', 'Clarisse Ndiaye', '+237699412890', 'clarisse@maisonelegance.cm', 'Luxury Apparel & Silk', '2024-02-12', 'ME', '#0071E3'],
            ['ten-atelier-lumiere', 'Atelier Lumière', 'Jean-Paul Mbarga', '+237677184512', 'contact@atelierlumiere.cm', 'Interior Lighting', '2023-09-04', 'AL', '#4F46E5'],
            ['ten-techhub', 'TechHub Mobile & Audio', 'Samuel Fotso', '+237694550931', 's.fotso@techhub.cm', 'Consumer Electronics', '2025-03-17', 'TH', '#0284C7'],
            ['ten-kiosk-cafe', 'Kiosk Café Torréfacteur', 'Amina Bello', '+237655881204', 'amina@kioskcafe.cm', 'Artisan Coffee & Bakery', '2025-06-09', 'KC', '#D97706'],
            ['ten-optique-royale', 'Optique Royale', 'Dr. Henri Etoundi', '+237699102265', 'henri@optiqueroyale.cm', 'Eyewear & Optometry', '2024-11-02', 'OR', '#7C3AED'],
            ['ten-savana-parfums', 'Savana Parfumerie', 'Nadine Kamga', '+237678901433', 'nadine@savanaparfums.cm', 'Fragrance & Cosmetics', '2024-10-15', 'SP', '#DB2777'],
            ['ten-bijoux-or', 'Comptoir Or & Montres', 'Ibrahim Oumarou', '+237691337840', 'ibrahim@comptoir-or.cm', 'Fine Jewelry', '2024-07-01', 'CO', '#B45309'],
            ['ten-pharma-express', 'Parapharmacie Vitale', 'Dr. Mireille Tchoua', '+237677621988', 'vitale@parapharma.cm', 'Health & Wellness', '2025-01-30', 'PV', '#059669'],
            ['ten-cuir-prestige', 'Cuir Prestige Maroquinerie', 'Franck Ndongo', '+237696724119', 'franck@cuirprestige.cm', 'Leather Goods', '2025-05-14', 'CP', '#92400E'],
            ['ten-studio-flora', 'Studio Flora Design', 'Sandrine Eboa', '+237656248910', 'sandrine@studioflora.cm', 'Botanicals & Decor', '2025-08-06', 'SF', '#16A34A'],
            ['ten-librairie-nova', 'Librairie Nova Presse', 'Olivier Ngassa', '+237699810452', 'olivier@novapresse.cm', 'Books & Stationery', '2026-12-01', 'LN', '#2563EB'],
            ['ten-mode-urbaine', 'Urban Threadz Studio', 'Kevin Mbah', '+237679456320', 'kevin@urbanthreadz.cm', 'Streetwear & Footwear', '2026-12-03', 'UT', '#E11D48'],
            ['ten-boulangerie-dor', 'Pâtisserie L\'Épi d\'Or', 'Chantal Biya-Fokou', '+237690124476', 'chantal@epidor.cm', 'Fine Pastry', '2023-01-05', 'EO', '#EA580C'],
            ['ten-digi-print', 'DigiPrint Express', 'Rodrigue Tchamba', '+237675309148', 'rodrigue@digiprint.cm', 'Business Services', '2025-07-10', 'DP', '#0D9488'],
        ];

        foreach ($tenants as [$slug, $business, $contact, $phone, $email, $category, $joined, $initials, $color]) {
            $user = User::updateOrCreate(['email' => $email], [
                'name' => $contact, 'phone' => $phone, 'password' => 'Tenant#2026',
                'role_id' => $role, 'active' => true, 'email_verified_at' => now(),
            ]);

            Tenant::updateOrCreate(['user_id' => $user->id], [
                'slug' => $slug, 'business_name' => $business, 'contact_name' => $contact, 'category' => $category,
                'joined_date' => $joined, 'avatar_initials' => $initials, 'accent_color' => $color,
            ]);
        }
    }
}
