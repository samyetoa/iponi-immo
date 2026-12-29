<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PruneNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function notify(User $user, string $createdAt, ?string $readAt = null): string
    {
        $id = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $id, 'type' => 'test', 'notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id,
            'data' => json_encode(['kind' => 'test', 'title' => 'Hello']), 'read_at' => $readAt,
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);

        return $id;
    }

    public function test_notifications_older_than_one_month_are_deleted_read_or_not(): void
    {
        $this->travelTo('2026-12-29 00:30:00');
        $user = User::factory()->create();

        $oldUnread = $this->notify($user, '2026-11-28 23:00:00');
        $oldRead = $this->notify($user, '2026-10-01 10:00:00', '2026-10-02 10:00:00');
        $recent = $this->notify($user, '2026-11-29 01:00:00');
        $today = $this->notify($user, '2026-12-29 00:00:00');

        $this->artisan('notifications:prune')->expectsOutputToContain('2 notification(s)')->assertSuccessful();

        $this->assertDatabaseMissing('notifications', ['id' => $oldUnread]);
        $this->assertDatabaseMissing('notifications', ['id' => $oldRead]);
        $this->assertDatabaseHas('notifications', ['id' => $recent]);
        $this->assertDatabaseHas('notifications', ['id' => $today]);
    }

    public function test_the_prune_runs_every_night(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'notifications:prune'));

        $this->assertNotNull($event, 'notifications:prune is not scheduled');
        $this->assertSame('30 0 * * *', $event->expression);
    }
}
