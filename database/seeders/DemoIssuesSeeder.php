<?php

namespace Database\Seeders;

use App\Enums\LeaseStatus;
use App\Models\Issue;
use App\Models\Lease;
use App\Models\Shop;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Demo shop issues built from the seeded shops, tenants and zone managers.
 *
 * Tenants report most problems from their own shop; the zone manager (who is also the default
 * assignee) reports the rest after a visit. Dates, severities and statuses vary shop by shop so
 * the issue list shows open, in-progress and resolved items of different ages.
 */
class DemoIssuesSeeder extends Seeder
{
    /** [title, detail, category, severity] */
    private const CATALOG = [
        ['Water leak under the sink', 'Water collects on the floor after rain and reaches the stock shelves.', 'Plumbing', 'High'],
        ['Blocked drain at the back', 'The drain behind the shop overflows when it rains.', 'Plumbing', 'Medium'],
        ['Flickering ceiling lights', 'Two tubes flicker and the breaker trips several times a day.', 'Electrical', 'Medium'],
        ['No power in the rear sockets', 'The sockets at the back of the shop have been dead since Monday.', 'Electrical', 'High'],
        ['Shutter lock jammed', 'The front shutter cannot be locked at night.', 'Security', 'High'],
        ['Broken padlock on the storage door', 'The storage door lock was forced open.', 'Security', 'Medium'],
        ['Waste left in the corridor', 'Boxes and bags have been left outside the unit for days.', 'Cleanliness', 'Low'],
        ['Rats seen near the bins', 'Several rats seen at the bins next to the shop at night.', 'Cleanliness', 'Medium'],
        ['Crack in the back wall', 'A hairline crack is growing near the window.', 'Structural', 'Medium'],
        ['Roof sheet lifted by the wind', 'One roof sheet is loose and bangs in the wind.', 'Structural', 'High'],
        ['Noise complaint from neighbour', 'Loud music after closing time, several evenings in a row.', 'Tenant complaint', 'Low'],
        ['Customers blocked by parked bikes', 'Motorbikes parked in front of the entrance block customers.', 'Tenant complaint', 'Low'],
    ];

    private const REPLIES = [
        'tenant' => ['It is getting worse, please send someone soon.', 'Thank you, I will be at the shop all day tomorrow.', 'Confirmed, it is fixed on my side too.', 'Still the same this morning.'],
        'public' => ['We have noted the problem and scheduled a visit.', 'A technician will pass by this week.', 'The repair is done, please confirm.', 'We are waiting for the spare part to arrive.'],
        'internal' => ['Quote requested from the contractor.', 'Checked on site: needs a technician, not a quick fix.', 'Cost within the zone budget, approved.'],
    ];

    public function run(): void
    {
        $this->call(DemoLeasesSeeder::class);

        mt_srand(crc32('demo-issues'));
        Issue::query()->delete(); // the demo data is rebuilt each time

        $today = Carbon::today();
        $leases = Lease::with(['shop.zone.manager', 'tenant.user'])->where('status', LeaseStatus::Active)->orderBy('id')->get();

        foreach ($leases as $lease) {
            $count = $this->pick([1, 1, 2, 2, 3]);
            for ($i = 0; $i < $count; $i++) {
                $this->createIssue($lease, $today, $i, $count);
            }
        }

        // Shops without a tenant can also have issues, reported by the zone manager.
        Shop::with('zone.manager')->whereDoesntHave('leases', fn ($q) => $q->where('status', LeaseStatus::Active))->orderBy('id')->get()
            ->each(function (Shop $shop) use ($today) {
                if ($this->pick([0, 1]) === 1) {
                    $this->insert($shop, null, $shop->zone->manager, $today->copy()->subDays($this->pick([4, 9, 21, 40])), 0);
                }
            });
    }

    private function createIssue(Lease $lease, Carbon $today, int $index, int $count): void
    {
        $shop = $lease->shop;
        $fromTenant = $this->pick([1, 1, 1, 0]) === 1;
        // Never before the lease started; older shops get older issues.
        $earliest = max(0, min(700, (int) $lease->start_date->diffInDays($today)));
        // Mostly recent problems, with some older history.
        $span = mt_rand(0, 9) < 7 ? min($earliest, 60) : $earliest;
        $age = $span > 1 ? mt_rand(1, $span) : 1;

        $this->insert($shop, $lease, $fromTenant ? $lease->tenant->user : $shop->zone->manager, $today->copy()->subDays($age), $index);
    }

    private function insert(Shop $shop, ?Lease $lease, $reporter, Carbon $at, int $index): void
    {
        [$title, $detail, $category, $severity] = self::CATALOG[mt_rand(0, count(self::CATALOG) - 1)];
        $manager = $shop->zone->manager;
        $age = (int) $at->diffInDays(Carbon::today());

        // Older issues are mostly resolved, recent ones still open or being handled.
        $status = match (true) {
            $age > 45 => $this->pick(['Resolved', 'Resolved', 'Resolved', 'In progress']),
            $age > 14 => $this->pick(['Resolved', 'In progress', 'In progress', 'Open']),
            default => $this->pick(['Open', 'Open', 'In progress']),
        };
        $resolvedAt = $status === 'Resolved' ? $at->copy()->addDays(min($age, mt_rand(1, 9))) : null;

        $issue = Issue::create([
            'shop_id' => $shop->id,
            'title' => $title,
            'detail' => $detail,
            'category' => $category,
            'severity' => $severity,
            'status' => $status,
            'reported_by' => $reporter?->id,
            'assigned_to' => $manager?->id,
            'resolved_at' => $resolvedAt?->toDateString(),
        ]);
        $this->stamp($issue, $at);

        $this->discuss($issue, $lease, $manager, $at, $status, $resolvedAt);
    }

    private function discuss(Issue $issue, ?Lease $lease, $manager, Carbon $at, string $status, ?Carbon $resolvedAt): void
    {
        $tenantUser = $lease?->tenant->user;
        $isTenantReport = $tenantUser && $issue->reported_by === $tenantUser->id;
        $notes = [];

        if ($status !== 'Open' && $manager) {
            $notes[] = [$manager->id, $this->reply('public'), false, $at->copy()->addDays(1)];
            $notes[] = [$manager->id, $this->reply('internal'), true, $at->copy()->addDays(1)];
        }
        if ($isTenantReport && mt_rand(0, 1)) {
            $notes[] = [$tenantUser->id, $this->reply('tenant'), false, $at->copy()->addDays(2)];
        }
        if ($status === 'Resolved' && $manager && $resolvedAt) {
            $notes[] = [$manager->id, 'The repair is done, please confirm.', false, $resolvedAt];
        }

        foreach ($notes as [$userId, $text, $internal, $when]) {
            $comment = $issue->comments()->create(['user_id' => $userId, 'text' => $text, 'internal' => $internal]);
            $comment->forceFill(['created_at' => $when->copy()->setTime(mt_rand(8, 17), mt_rand(0, 59)), 'updated_at' => $when])->saveQuietly();
        }
    }

    private function stamp(Issue $issue, Carbon $at): void
    {
        $issue->forceFill(['created_at' => $at->copy()->setTime(9, 0), 'updated_at' => $issue->resolved_at ?? $at])->saveQuietly();
    }

    /**
     * @template T
     *
     * @param  list<T>  $options
     * @return T
     */
    private function pick(array $options)
    {
        return $options[mt_rand(0, count($options) - 1)];
    }

    private function reply(string $kind): string
    {
        return $this->pick(self::REPLIES[$kind]);
    }
}
