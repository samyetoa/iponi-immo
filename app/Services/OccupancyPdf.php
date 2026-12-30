<?php

namespace App\Services;

use App\Models\User;
use App\Support\Catalog;
use App\Support\DocumentPdf;

/** Shop occupation by zone, drawn with the occupancy template chosen in Settings > PDF templates. */
class OccupancyPdf
{
    public function render(User $user, ?string $zone = null): string
    {
        ['app' => $app] = DocumentPdf::settings();
        $m = fn (int|float $n) => DocumentPdf::money($n, $app['currency']);

        $zones = collect(Catalog::zones($user))->when($zone, fn ($c) => $c->where('id', $zone))->values();
        $shops = collect(Catalog::shops($user))->whereIn('complexId', $zones->pluck('id'));

        $rows = [];
        $tot = ['shops' => 0, 'occupied' => 0, 'area' => 0, 'rentedArea' => 0, 'roll' => 0, 'potential' => 0];
        $vacant = [];
        foreach ($zones as $z) {
            $s = $shops->where('complexId', $z['id']);
            $occupied = $s->filter(fn ($x) => $x['leaseId'] !== null);
            $roll = (int) $occupied->sum('monthlyRent');
            $area = (int) $s->sum('areaSqm');
            $rentedArea = (int) $occupied->sum('areaSqm');
            $potential = (int) $s->sum('monthlyRent');
            $rows[] = [
                $z['name'], (string) $s->count(), (string) $occupied->count(), (string) ($s->count() - $occupied->count()),
                $s->count() ? round($occupied->count() / $s->count() * 100).' %' : '-', $rentedArea.' / '.$area.' m2', $m($roll),
            ];
            $tot['shops'] += $s->count();
            $tot['occupied'] += $occupied->count();
            $tot['area'] += $area;
            $tot['rentedArea'] += $rentedArea;
            $tot['roll'] += $roll;
            $tot['potential'] += $potential;
            if ($s->count() > $occupied->count()) {
                $vacant[] = $z['name'].': '.$s->filter(fn ($x) => $x['leaseId'] === null)->pluck('code')->sort()->implode(', ');
            }
        }
        $free = $tot['shops'] - $tot['occupied'];
        $rate = $tot['shops'] ? round($tot['occupied'] / $tot['shops'] * 100) : 0;
        $scope = $zone ? ($zones->first()['name'] ?? __('Zone')) : __('All zones');

        $zoneIds = \App\Models\Zone::whereIn('slug', $zones->pluck('id'))->pluck('id');
        $collect = [];
        $billedAll = $paidAll = 0;
        foreach ($zones as $z) {
            $inv = \App\Models\Invoice::whereHas('lease.shop.zone', fn ($q) => $q->where('slug', $z['id']))->get();
            $billed = (int) $inv->sum('amount_due');
            $paid = (int) $inv->sum('amount_paid');
            $late = $inv->filter(fn ($i) => $i->balance() > 0 && $i->due_date->isPast())->count();
            $collect[] = [$z['name'], $m($billed), $m($paid), $m(max(0, $billed - $paid)), $billed ? round($paid / $billed * 100).' %' : '-', (string) $late];
            $billedAll += $billed;
            $paidAll += $paid;
        }
        $expiring = \App\Models\Lease::active()->with('shop.zone', 'tenant')->whereIn('shop_id', \App\Models\Shop::whereIn('zone_id', $zoneIds)->select('id'))
            ->whereDate('end_date', '<=', now()->addDays(90))->orderBy('end_date')->get();
        $availableRows = $shops->filter(fn ($x) => $x['leaseId'] === null)->sortBy('code')->map(fn ($x) => [$x['code'], $x['complexName'], $x['areaSqm'].' m2', $x['floor'] ?: '-', $m($x['monthlyRent']), __(':count mo.', ['count' => $x['cautionMonths'] ?? 2])])->values()->all();

        $notes = [[__('How to read this report'), __('A shop counts as occupied while it has an active subscription. The occupancy rate is occupied shops divided by all shops of the zone. The rent roll is the monthly rent of the occupied shops; the potential rent is what the zone would bring if every shop were let.')]];

        return DocumentPdf::render([[
            'doc' => 'occupancy', 'title' => __('OCCUPANCY'), 'number' => now()->format('d/m/Y'),
            'badge' => [__(':rate % OCCUPIED', ['rate' => $rate]), $rate >= 80 ? 'green' : ($rate >= 50 ? 'amber' : 'red')],
            'meta' => [[__('Report date'), now()->format('d/m/Y H:i')], [__('Scope'), $scope], [__('Zones'), (string) $zones->count()], [__('Prepared by'), $user->name]],
            'from' => ['name' => $app['company'], 'lines' => [__('Shop occupation statement')]],
            'to' => ['heading' => __('Coverage'), 'name' => $scope, 'lines' => [trans_choice(':shops shops in :count zone|:shops shops in :count zones', $zones->count(), ['shops' => $tot['shops']])]],
            'facts' => [[__('Shops'), (string) $tot['shops']], [__('Occupied'), (string) $tot['occupied']], [__('Available'), (string) $free], [__('Occupancy'), $rate.' %']],
            'columns' => [[__('Zone'), 4, 'left'], [__('Shops'), 1, 'right'], [__('Occupied'), 1.4, 'right'], [__('Available'), 1.4, 'right'], [__('Rate'), 1.1, 'right'], [__('Area rented'), 2.3, 'right'], [__('Rent roll'), 2.6, 'right']],
            'rows' => $rows,
            'summary' => [
                [__('Monthly rent roll'), $m($tot['roll']), false],
                [__('Potential rent'), $m($tot['potential']), false],
                [__('Rent not earned'), $m(max(0, $tot['potential'] - $tot['roll'])), true],
            ],
            'sections' => [
                [
                    'title' => __('Rent collection by zone'),
                    'columns' => [[__('Zone'), 4, 'left'], [__('Billed'), 2.4, 'right'], [__('Collected'), 2.4, 'right'], [__('Outstanding'), 2.4, 'right'], [__('Rate'), 1.4, 'right'], [__('Late'), 1, 'right']],
                    'rows' => $collect,
                    'total' => count($collect) > 1 ? [__('Total'), $m($billedAll), $m($paidAll), $m(max(0, $billedAll - $paidAll)), $billedAll ? round($paidAll / $billedAll * 100).' %' : '-', ''] : null,
                ],
                [
                    'title' => __('Subscriptions ending within 90 days'),
                    'columns' => [[__('Shop'), 1.4, 'left'], [__('Tenant'), 4, 'left'], [__('Zone'), 3, 'left'], [__('Ends'), 1.8, 'left'], [__('Days left'), 1.4, 'right'], [__('Rent'), 2.2, 'right']],
                    'rows' => $expiring->map(fn ($l) => [$l->shop->code, $l->tenant->displayName(), $l->shop->zone->name, $l->end_date->format('d/m/Y'), (string) max(0, (int) now()->startOfDay()->diffInDays($l->end_date->copy()->startOfDay(), false)), $m($l->monthly_rent)])->all(),
                ],
                [
                    'title' => __('Available shops'),
                    'columns' => [[__('Shop'), 1.4, 'left'], [__('Zone'), 4, 'left'], [__('Area'), 1.6, 'left'], [__('Floor'), 2.2, 'left'], [__('Monthly rent'), 2.4, 'right'], [__('Caution'), 1.4, 'right']],
                    'rows' => $availableRows,
                ],
            ],
            'notes' => $notes,
            'signatures' => [__('Prepared by'), __('Approved by')],
        ]]);
    }
}
