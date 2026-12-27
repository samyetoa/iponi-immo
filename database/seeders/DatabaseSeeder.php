<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $this->call(DemoShopsSeeder::class);
        $this->call(DemoLeasesSeeder::class);
        $this->call(DemoPaymentsSeeder::class);
        $this->call(DemoRemindersSeeder::class);
        $this->call(DemoOperationsSeeder::class);
        $this->call(DemoIssuesSeeder::class);

        User::updateOrCreate(['email' => 'test@example.com'], [
            'name' => 'Test User',
            'phone' => '+237600000000',
            'password' => 'password',
            'email_verified_at' => now(),
        ]);

        // Tenant account for trying the phone + password + SMS-code login.
        User::updateOrCreate(['email' => 'tenant@example.com'], [
            'name' => 'Demo Tenant',
            'phone' => '+237611111111',
            'password' => 'Tenant#2026',
            'email_verified_at' => now(),
        ]);
    }
}
