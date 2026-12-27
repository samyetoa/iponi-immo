<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DemoOperationsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OperationsPageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::where('email', 'admin@boutikflow.cm')->firstOrFail();
    }

    public function test_the_page_gets_the_work_orders_from_the_database(): void
    {
        $this->seed(DemoOperationsSeeder::class);

        $this->actingAs($this->admin())->get('/operations')->assertInertia(fn (Assert $p) => $p
            ->component('manager/Operations')->has('dbOrders', 7)->has('dbShops', 28)
            ->where('dbOrders.6.title', 'Fix water leak under the sink')
            ->where('dbOrders.6.shopId', 'shop-a01')
            ->has('dbOrders.6.checklist', 0));
    }

    public function test_zone_staff_only_see_orders_of_their_zone(): void
    {
        $this->seed(DemoOperationsSeeder::class);
        $manager = User::where('email', 'paul@boutikflow.cm')->firstOrFail();
        $manager->update(['role_id' => Role::where('name', 'Accountant')->value('id')]); // zone managers have no access here, other staff are limited to their zones

        $count = WorkOrder::whereHas('shop.zone', fn ($q) => $q->where('slug', 'akwa-gallery'))->count();

        $this->actingAs($manager)->get('/operations')->assertInertia(fn (Assert $p) => $p->has('dbOrders', $count));
    }

    public function test_a_work_order_can_be_created_updated_and_completed(): void
    {
        $this->seed(DemoOperationsSeeder::class);
        $admin = $this->admin();

        $this->actingAs($admin)->post('/operations', [
            'shopId' => 'shop-a01', 'type' => 'Inspection', 'title' => '<b>Check wiring</b>', 'priority' => 'High', 'scheduledFor' => now()->addDays(3)->toDateString(), 'cost' => 5000,
        ])->assertSessionHasNoErrors();

        $order = WorkOrder::where('title', 'Check wiring')->firstOrFail();
        $this->assertSame('Scheduled', $order->status->value);
        $this->assertCount(5, $order->checklistItems);

        $first = $order->checklistItems->first();
        $this->actingAs($admin)->patch("/operations/{$order->id}", ['checklist' => [['label' => $first->label, 'done' => true]]])->assertSessionHasNoErrors();
        $this->assertTrue($first->fresh()->done);

        $this->actingAs($admin)->patch("/operations/{$order->id}", ['status' => 'Done'])->assertSessionHasNoErrors();
        $this->assertSame('Done', $order->fresh()->status->value);
        $this->assertSame(0, $order->checklistItems()->where('done', false)->count());
    }

    public function test_invalid_orders_and_other_zones_are_rejected(): void
    {
        $this->seed(DemoOperationsSeeder::class);
        $chantal = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();
        $chantal->update(['role_id' => Role::where('name', 'Accountant')->value('id')]); // zone managers have no access here, other staff are limited to their zones

        $this->actingAs($this->admin())->post('/operations', ['shopId' => 'x', 'type' => 'Nope', 'title' => '', 'priority' => 'Huge'])
            ->assertSessionHasErrors(['shopId', 'type', 'title', 'priority']);

        $akwaShop = Shop::whereHas('zone', fn ($q) => $q->where('slug', 'akwa-gallery'))->firstOrFail();
        $key = 'shop-'.strtolower(str_replace('-', '', $akwaShop->code));
        $this->actingAs($chantal)->post('/operations', ['shopId' => $key, 'type' => 'Repair', 'title' => 'x', 'priority' => 'Low'])->assertSessionHasErrors('shopId');
    }
}
