<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Support\Catalog;
use App\Support\SimplePdf;

/** "Collections by collector" report, drawn with the reports template chosen in Settings > PDF templates. */
class CollectionReportPdf
{
    /** @return array<string, mixed> */
    private function settings(): array
    {
        $d = ['templates' => ['report' => 'classic'], 'paper' => 'A4', 'orientation' => 'portrait', 'accent' => __('#0071E3'), 'showLogo' => true, 'showSignature' => true, 'footer' => ''];

        return [
            'pdf' => array_replace_recursive($d, (array) Setting::get('pdf', [])),
            'app' => array_replace(['company' => 'BoutikFlow', 'currency' => 'FCFA'], (array) Setting::get('app', [])),
        ];
    }

    /** @return list<array<string, mixed>> */
    /**
     * One row per person who actually received money: a tenant may pay the zone's manager or an administrator,
     * so the receipt's issuer decides, not the zone. Zone managers always appear (with their zones), even at 0.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(User $user, string $period, ?string $zone = null, ?string $collector = null): array
    {
        $in = fn (string $date) => $period === 'all' || str_starts_with($date, $period);
        $zones = collect(Catalog::zones($user))->when($zone, fn ($c) => $c->where('id', $zone))->values();
        $zoneNames = $zones->pluck('name')->all();
        $blank = fn () => ['zones' => [], 'collected' => 0, 'cash' => 0, 'momo' => 0, 'bank' => 0, 'receipts' => 0];

        $map = [];
        foreach ($zones as $z) {
            if ($z['managerId']) {
                $map[$z['managerId']] ??= $blank();
                $map[$z['managerId']]['zones'][] = $z['name'];
            }
        }
        foreach (Catalog::receipts($user) as $r) {
            if (! $in($r['paidAt']) || ! in_array($r['complexName'], $zoneNames, true)) {
                continue;
            }
            $g = &$map[(string) ($r['issuedById'] ?? '')];
            $g ??= $blank();
            if (! in_array($r['complexName'], $g['zones'], true)) {
                $g['zones'][] = $r['complexName'];
            }
            $g['collected'] += $r['amountPaid'];
            $g['receipts']++;
            $k = ['Cash' => 'cash', 'Mobile Money' => 'momo', 'Bank Transfer' => 'bank'][$r['paymentMethod']] ?? null;
            if ($k) {
                $g[$k] += $r['amountPaid'];
            }
            unset($g);
        }

        if ($collector !== null) {
            $want = $collector === '__none' ? '' : $collector;
            $map = array_filter($map, fn ($k) => (string) $k === $want, ARRAY_FILTER_USE_KEY);
        }

        $names = User::whereIn('id', array_filter(array_keys($map)))->pluck('name', 'id');
        $rows = [];
        foreach ($map as $id => $g) {
            $rows[] = $g + ['id' => (string) $id, 'name' => $names[$id] ?? __('No collector (online)')];
        }
        usort($rows, fn ($a, $b) => $b['collected'] <=> $a['collected']);

        return $rows;
    }

    /** What was billed in the period for the zones in scope. It is the zones' target, not a duty of any one collector. */
    public function billedTotal(User $user, string $period, ?string $zone = null): int
    {
        $zoneNames = collect(Catalog::zones($user))->when($zone, fn ($c) => $c->where('id', $zone))->pluck('name')->all();

        return (int) collect(Catalog::invoices($user))
            ->filter(fn ($i) => ($period === 'all' || str_starts_with($i['dueDate'], $period)) && in_array($i['complexName'], $zoneNames, true))
            ->sum('amountDue');
    }

    public function render(User $user, string $period, ?string $zone = null, ?string $collector = null): string
    {
        ['pdf' => $cfg, 'app' => $app] = $this->settings();
        $rows = $this->rows($user, $period, $zone, $collector);
        $zoneName = $zone ? (collect(Catalog::zones($user))->firstWhere('id', $zone)['name'] ?? null) : null;
        $tpl = $cfg['templates']['collection'] ?? $cfg['templates']['report'] ?? 'classic';
        $accent = SimplePdf::rgb($cfg['accent']);
        $pdf = SimplePdf::sized($cfg['paper'], $cfg['orientation'] === 'landscape');
        $W = $pdf->width;
        $H = $pdf->height;
        $L = 40.0;
        $R = $W - 40;
        $money = fn (int $n) => number_format($n, 0, ',', ' ');
        $label = $period === 'all' ? __('All time') : (strlen($period) === 4 ? __('Year :year', ['year' => $period]) : ucfirst(\Illuminate\Support\Carbon::parse($period.'-01')->locale(app()->getLocale())->translatedFormat('F Y')));
        $cols = [[__('Collector'), 0, false], [__('Cash'), .52, true], [__('Mobile Money'), .64, true], [__('Bank'), .76, true], [__('Collected'), .88, true], [__('Share'), 1, true]];
        $cx = fn (float $f) => $L + ($R - $L) * $f;
        $ink = [0.11, 0.11, 0.12];

        $page = function () use (&$y, $pdf, $tpl, $accent, $cfg, $app, $label, $W, $H, $L, $R, $ink, $zoneName) {
            $pdf->addPage();
            $name = $cfg['showLogo'] ? $app['company'] : '';
            if ($tpl === 'modern') {
                $pdf->rect(0, $H - 70, $W, 70, $accent);
                $pdf->text($L, $H - 42, $name, 16, true, 0, [1, 1, 1])->textRight($R, $H - 42, __('COLLECTIONS'), 14, true, 0, [1, 1, 1]);
                $y = $H - 100;
            } else {
                $pdf->text($L, $H - 50, $name, 16, true, 0, $tpl === 'minimal' ? $ink : $accent)->textRight($R, $H - 50, __('COLLECTIONS'), 14, true, 0, $tpl === 'minimal' ? $ink : $accent);
                if ($tpl === 'classic') {
                    $pdf->rect($L, $H - 62, $R - $L, 1.2, $accent);
                }
                $y = $H - 90;
            }
            $pdf->text($L, $y, __('Collections by collector'), 12, true)->textRight($R, $y, $label, 10, false, 0.4);
            $y -= 16;
            $pdf->text($L, $y, __('Zone: :name', ['name' => $zoneName ?? __('All zones')]), 9, false, 0.4);
            $y -= 26;
        };
        $head = function () use (&$y, $pdf, $tpl, $accent, $cols, $cx, $L, $R, $ink) {
            if ($tpl === 'modern') {
                $pdf->rect($L, $y - 5, $R - $L, 18, [$accent[0] * .15 + .85, $accent[1] * .15 + .85, $accent[2] * .15 + .85]);
            } elseif ($tpl === 'classic') {
                $pdf->rect($L, $y - 5, $R - $L, 18, [$accent[0] * .2 + .8, $accent[1] * .2 + .8, $accent[2] * .2 + .8]);
            }
            foreach ($cols as [$t, $f, $right]) {
                $right ? $pdf->textRight($cx($f), $y, $t, 9, true, 0, $ink) : $pdf->text($L + 4, $y, $t, 9, true, 0, $ink);
            }
            if ($tpl === 'minimal') {
                $pdf->rect($L, $y - 7, $R - $L, 0.8, $accent);
            }
            $y -= 24;
        };

        $page();
        $head();
        $tot = ['collected' => 0, 'cash' => 0, 'momo' => 0, 'bank' => 0];
        $grand = array_sum(array_column($rows, 'collected'));
        $billed = $this->billedTotal($user, $period, $zone);
        foreach ($rows as $i => $r) {
            if ($y < 110) {
                $page();
                $head();
            }
            if ($tpl === 'modern' && $i % 2 === 1) {
                $pdf->rect($L, $y - 5, $R - $L, 18, [0.96, 0.96, 0.97]);
            }
            $rate = $grand ? (int) round($r['collected'] / $grand * 100) : 0;
            $pdf->text($L + 4, $y, $r['name'], 10, true);
            if ($r['zones']) {
                $pdf->text($L + 4, $y - 10, implode(', ', $r['zones']), 7, false, 0.5);
            }
            foreach ([['cash', .52], ['momo', .64], ['bank', .76], ['collected', .88]] as [$k, $f]) {
                $pdf->textRight($cx($f), $y, $money($r[$k]), 10, $k === 'collected');
            }
            $pdf->textRight($cx(1), $y, $rate.'%', 10);
            if ($tpl !== 'modern') {
                $pdf->rule($y - 14, $L, $R);
            }
            foreach (array_keys($tot) as $k) {
                $tot[$k] += $r[$k];
            }
            $y -= 30;
        }
        if (! $rows) {
            $pdf->text($L + 4, $y, __('No collections for this period.'), 10, false, 0.5);
        }

        $y -= 6;
        $pdf->rule($y + 12, $L, $R);
        $rate = $tot['collected'] ? 100 : 0;
        $pdf->text($L + 4, $y - 6, __('TOTAL'), 11, true, 0, $accent);
        foreach ([['cash', .52], ['momo', .64], ['bank', .76], ['collected', .88]] as [$k, $f]) {
            $pdf->textRight($cx($f), $y - 6, $money($tot[$k]), 11, true, 0, $accent);
        }
        $pdf->textRight($cx(1), $y - 6, $rate.'%', 11, true, 0, $accent);
        $pdf->text($L + 4, $y - 24, __('Amounts in :currency. Billed in period: :billed.', ['currency' => $app['currency'], 'billed' => $money($billed)]), 8, false, 0.5);

        if ($cfg['showSignature']) {
            $pdf->rule(95, $L, $L + 150)->text($L, 83, __('Signature'), 8, false, 0.5);
        }
        if (! empty($cfg['footer'])) {
            $pdf->text($L, 45, (string) $cfg['footer'], 8, false, 0.5);
        }

        return $pdf->render();
    }
}
