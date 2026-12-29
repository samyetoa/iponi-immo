<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Services\PhoneLoginCode;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Create the hidden super admin, or give it a new password. It is an administrator that never appears in
 * the app's user lists and that other administrators cannot change, deactivate or delete: the way back in
 * if every other administrator loses access. Run it from a server terminal (e.g. Laravel Cloud's commands).
 */
class SuperAdminCommand extends Command
{
    protected $signature = 'app:super-admin {phone : Cameroon phone number, e.g. 671178965} {--name=Super Admin}';

    protected $description = 'Create the hidden super admin, or reset its password, and print the new password';

    public function handle(): int
    {
        $phone = PhoneLoginCode::normalizePhone((string) $this->argument('phone'));
        if (strlen($phone) < 12) {
            $this->error('That phone number does not look right.');

            return self::FAILURE;
        }

        $role = Role::where('name', 'Administrator')->value('id');
        if (! $role) {
            $this->call('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);
            $role = Role::where('name', 'Administrator')->value('id');
        }

        $user = User::where('phone', $phone)->first();
        if ($user && ! $user->is_super_admin && ! $this->confirm("{$user->name} already uses {$phone}. Make this account the super admin?")) {
            return self::FAILURE;
        }

        $password = Str::password(14, symbols: false);
        $user ??= new User(['name' => $this->option('name'), 'email' => 'super-admin-'.Str::lower(Str::random(8)).'@iponi-immo.invalid']);
        $user->fill(['phone' => $phone, 'password' => $password, 'role_id' => $role, 'active' => true, 'must_change_password' => false]);
        $user->forceFill(['is_super_admin' => true, 'email_verified_at' => $user->email_verified_at ?? now()])->save();

        $this->info("Super admin ready: {$user->name}, phone {$phone}");
        $this->line("Password: {$password}");
        $this->line('Sign in with this phone and password; the login code arrives by SMS. Change the password after signing in.');

        return self::SUCCESS;
    }
}
