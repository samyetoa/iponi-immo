<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    /** @var list<string> */
    public const PERMISSIONS = ['Manage shops', 'Manage leases', 'Record payments', 'View reports', 'Manage users'];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }

        $roles = [
            'Administrator' => ['Full access to everything', '#5856D6', self::PERMISSIONS],
            'Property Manager' => ['Runs shops, leases and billing', '#0071E3', ['Manage shops', 'Manage leases', 'Record payments', 'View reports']],
            'Accountant' => ['Payments and financial reports', '#FF9500', ['Record payments', 'View reports']],
            'Viewer' => ['Read-only access to reports', '#8e8e93', ['View reports']],
            'Tenant' => ['Tenant portal only', '#34C759', []],
        ];

        foreach ($roles as $name => [$description, $color, $permissions]) {
            $role = Role::updateOrCreate(['name' => $name], ['description' => $description, 'color' => $color]);
            // Defaults for a new role only: running this again keeps what administrators chose since.
            if ($role->wasRecentlyCreated || $name === 'Administrator') {
                $role->permissions()->sync(Permission::whereIn('name', $permissions)->pluck('id'));
            }
        }
    }
}
