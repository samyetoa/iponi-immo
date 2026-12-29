<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoShopsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The bell on every page: the latest 20 notifications and the unread total, read in one query. */
class NotificationBellTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_bell_counts_every_unread_notification_and_lists_the_latest_twenty(): void
    {
        $this->seed(DemoShopsSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $other = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();
        $start = CarbonImmutable::parse('2026-12-01 08:00');

        // 25 for the admin, oldest first: the 3 newest and the 2 oldest unread (5 in all, 2 beyond the latest 20).
        foreach (range(1, 25) as $i) {
            $admin->notifications()->create([
                'id' => (string) Str::uuid(), 'type' => 'test',
                'data' => ['kind' => 'invoice', 'title' => "Note {$i}", 'detail' => '', 'tone' => 'green'],
                'read_at' => $i > 22 || $i <= 2 ? null : $start,
                'created_at' => $start->addMinutes($i), 'updated_at' => $start->addMinutes($i),
            ]);
        }
        // Someone else's unread notification is not counted.
        $other->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => ['title' => 'Not mine'], 'read_at' => null]);

        $this->actingAs($admin)->get('/settings/profile')->assertInertia(fn (Assert $p) => $p
            ->where('dbNotifications.unread', 5)
            ->has('dbNotifications.items', 20)
            ->where('dbNotifications.items.0.title', 'Note 25')
            ->where('dbNotifications.items.0.read', false)
            ->where('dbNotifications.items.19.title', 'Note 6'));
    }

    public function test_a_user_without_notifications_has_an_empty_bell(): void
    {
        $this->seed(DemoShopsSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();

        $this->actingAs($admin)->get('/settings/profile')->assertInertia(fn (Assert $p) => $p
            ->where('dbNotifications.unread', 0)->has('dbNotifications.items', 0));
    }
}
