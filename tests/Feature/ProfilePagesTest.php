<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfilePagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->value('id'), 'phone' => '+237600000'.random_int(100, 999)]);
    }

    public function test_my_profile_shows_the_signed_in_user_from_the_database(): void
    {
        $user = $this->staff('Property Manager');

        $this->actingAs($user)->get('/configuration/profile')->assertInertia(fn (Assert $p) => $p
            ->component('manager/Profile')
            ->where('profile.email', $user->email)
            ->where('profile.role', 'Property Manager')
            ->has('roles', 5));
    }

    public function test_a_user_can_update_their_own_profile(): void
    {
        $user = $this->staff('Accountant');

        $this->actingAs($user)->patch('/configuration/profile', [
            'name' => 'New Name', 'title' => 'Chief', 'email' => 'new@example.com', 'phone' => '+237 699 111 222',
        ])->assertSessionHasNoErrors();

        $this->assertSame(['New Name', 'Chief', 'new@example.com'], [$user->fresh()->name, $user->fresh()->title, $user->fresh()->email]);
    }

    public function test_a_user_can_change_their_password_only_with_the_current_one(): void
    {
        $user = $this->staff('Viewer');

        $this->actingAs($user)->put('/configuration/profile/password', [
            'current_password' => 'wrong', 'password' => 'Newpass#2026', 'password_confirmation' => 'Newpass#2026',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($user)->put('/configuration/profile/password', [
            'current_password' => 'password', 'password' => 'Newpass#2026', 'password_confirmation' => 'Newpass#2026',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('Newpass#2026', $user->fresh()->password));
    }

    public function test_only_users_who_can_manage_users_may_edit_another_user(): void
    {
        $target = $this->staff('Viewer');
        $payload = ['name' => 'Edited', 'title' => '', 'email' => $target->email, 'phone' => $target->phone, 'active' => false];

        $this->actingAs($this->staff('Property Manager'))->patch("/configuration/users/{$target->id}", $payload)->assertForbidden();

        $this->actingAs($this->staff('Administrator'))->patch("/configuration/users/{$target->id}", $payload)->assertSessionHasNoErrors();
        $this->assertSame('Edited', $target->fresh()->name);
        $this->assertFalse($target->fresh()->active);
    }

    public function test_an_administrator_cannot_deactivate_their_own_account(): void
    {
        $admin = $this->staff('Administrator');

        $this->actingAs($admin)->patch("/configuration/users/{$admin->id}", [
            'name' => $admin->name, 'title' => '', 'email' => $admin->email, 'phone' => $admin->phone, 'active' => false,
        ])->assertSessionHasErrors('active');

        $this->assertTrue($admin->fresh()->active);
    }
}
