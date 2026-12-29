<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoUsersSeeder::class);
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();

        $this->artisan('app:super-admin', ['phone' => '655443322'])->assertSuccessful();
        $this->super = User::where('phone', '+237655443322')->firstOrFail();
    }

    public function test_the_command_creates_a_hidden_administrator_with_a_password(): void
    {
        $this->assertTrue($this->super->is_super_admin);
        $this->assertTrue($this->super->isAdministrator());
        $this->assertTrue($this->super->active);

        // Running it again only gives a new password: still one account.
        $old = $this->super->password;
        $this->artisan('app:super-admin', ['phone' => '+237 655 44 33 22'])->assertSuccessful();
        $this->assertSame(1, User::where('is_super_admin', true)->count());
        $this->assertNotSame($old, $this->super->fresh()->password);
    }

    public function test_it_is_not_in_the_users_list(): void
    {
        $this->actingAs($this->admin)->get('/configuration/users')
            ->assertInertia(fn ($page) => $page->where('users', fn ($users) => collect($users)->pluck('id')->doesntContain((string) $this->super->id)
                && collect($users)->pluck('id')->contains((string) $this->admin->id)));
    }

    public function test_other_administrators_cannot_change_deactivate_or_delete_it(): void
    {
        $this->actingAs($this->admin)->patch("/configuration/users/{$this->super->id}", [
            'name' => 'X', 'email' => 'x@example.com', 'phone' => '+237655443322', 'password' => 'NewPassword#2026',
        ])->assertForbidden();
        $this->actingAs($this->admin)->post('/configuration/users/active', ['ids' => [$this->super->id], 'active' => false])->assertForbidden();
        $this->actingAs($this->admin)->post('/records/delete', ['type' => 'user', 'ids' => [(string) $this->super->id]]);

        $super = $this->super->fresh();
        $this->assertNotNull($super);
        $this->assertTrue($super->active);
        $this->assertFalse(Hash::check('NewPassword#2026', $super->password));
    }
}
