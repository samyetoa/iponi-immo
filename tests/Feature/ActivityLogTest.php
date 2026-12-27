<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Shop;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\Zone;
use App\Services\ActivityLogService;
use Database\Seeders\DemoOperationsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoOperationsSeeder::class);
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
    }

    private function last(string $action): ActivityLog
    {
        return ActivityLog::where('action', $action)->latest('id')->firstOrFail();
    }

    public function test_the_service_records_who_what_and_where_and_hides_secrets(): void
    {
        $shop = Shop::firstOrFail();

        $this->actingAs($this->admin);
        app(ActivityLogService::class)->record('test.did', '<b>Did</b> a thing', $shop, ['password' => 'secret', 'nested' => ['code' => '123456', 'ok' => 1]]);

        $log = $this->last('test.did');
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertSame('Did a thing', $log->description);
        $this->assertTrue($log->subject->is($shop));
        $this->assertSame('[hidden]', $log->properties['password']);
        $this->assertSame('[hidden]', $log->properties['nested']['code']);
        $this->assertSame(1, $log->properties['nested']['ok']);
    }

    public function test_logging_never_breaks_the_action(): void
    {
        $this->actingAs($this->admin);

        $this->assertNull(app(ActivityLogService::class)->record('test.bad', 'unencodable details', null, ['broken' => "\xB1\x31"]));
    }

    public function test_shop_actions_are_logged(): void
    {
        $shop = ['code' => 'L-01', 'complexId' => 'akwa-gallery', 'areaSqm' => 20, 'monthlyRent' => 100000];

        $this->actingAs($this->admin)->post('/shops', $shop);
        $this->assertSame('Added shop L-01', $this->last('shop.created')->description);

        $this->actingAs($this->admin)->patch('/shops/L-01', [...$shop, 'monthlyRent' => 150000]);
        $this->assertSame(['from' => 100000, 'to' => 150000], $this->last('shop.updated')->properties['changes']['monthly_rent']);
    }

    public function test_work_order_actions_are_logged(): void
    {
        $this->actingAs($this->admin)->post('/operations', ['shopId' => 'shop-a01', 'type' => 'Repair', 'title' => 'Logged order', 'priority' => 'Low']);
        $order = WorkOrder::where('title', 'Logged order')->firstOrFail();
        $this->assertTrue($this->last('work_order.created')->subject->is($order));

        $this->actingAs($this->admin)->patch("/operations/{$order->id}", ['status' => 'Done']);
        $this->assertSame('Done', $this->last('work_order.updated')->properties['changes']['status']['to']);
    }

    public function test_only_shop_operations_are_logged(): void
    {
        $this->actingAs($this->admin)->put('/configuration/profile/password', [
            'current_password' => 'Admin#2026', 'password' => 'Newpass#2026', 'password_confirmation' => 'Newpass#2026',
        ])->assertSessionHasNoErrors();
        $target = User::where('email', 'paul@boutikflow.cm')->firstOrFail();
        $this->actingAs($this->admin)->patch("/configuration/users/{$target->id}", ['name' => 'Paul E.', 'title' => '', 'email' => $target->email, 'phone' => $target->phone]);
        $this->actingAs($this->admin)->post('/logout');

        $this->assertSame(0, ActivityLog::count());
    }

    public function test_failed_requests_are_not_logged_as_successes(): void
    {
        $this->actingAs($this->admin)->post('/shops', ['code' => 'bad code!']);

        $this->assertSame(0, ActivityLog::where('action', 'shop.created')->count());
    }

    public function test_zone_actions_are_logged(): void
    {
        $this->actingAs($this->admin)->post('/zones', ['name' => 'Logged Zone']);
        $this->assertSame('Added zone Logged Zone', $this->last('zone.created')->description);
        $this->assertTrue($this->last('zone.created')->subject->is(Zone::where('name', 'Logged Zone')->first()));

        $this->actingAs($this->admin)->patch('/zones/logged-zone', ['name' => 'Logged Zone 2']);
        $this->assertSame(['from' => 'Logged Zone', 'to' => 'Logged Zone 2'], $this->last('zone.updated')->properties['changes']['name']);
    }
}
