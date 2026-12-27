<?php

namespace App\Services;

use App\Models\CommissionPayment;
use App\Support\DocumentPdf;

/** The PDF of one commission payment action (one or several months), drawn with the commission template chosen in Settings. */
class CommissionPdf
{
    /** @param  iterable<CommissionPayment>  $payments  rows recorded together */
    public function render(iterable $payments, ?string $beneficiary = null): string
    {
        ['app' => $app] = DocumentPdf::settings();
        $m = fn (int|float $n) => DocumentPdf::money($n, $app['currency']);
        $list = collect($payments)->sortBy('month')->values();
        $list->each->loadMissing('payer');
        $first = $list->first();
        $paid = (int) $list->sum('amount');
        $due = (int) $list->sum('due');
        $left = max(0, $due - $paid);
        $month = fn ($mo) => \Carbon\Carbon::createFromFormat('Y-m', $mo)->format('F Y');

        return DocumentPdf::render([[
            'doc' => 'commission', 'title' => 'COMMISSION INVOICE', 'number' => $list->count() === 1 ? $first->reference : $first->reference.' +'.($list->count() - 1),
            'badge' => [$left > 0 ? 'PARTIAL PAYMENT' : 'PAID', $left > 0 ? 'amber' : 'green'],
            'meta' => [
                ['Payment date', $first->paid_at->format('d/m/Y H:i')], ['Months covered', (string) $list->count()],
                ['Recorded by', $first->payer->name ?? '-'], ['Amount paid', $m($paid)],
            ],
            'from' => ['name' => $app['company'], 'lines' => ['Management commission statement']],
            'to' => ['heading' => 'Beneficiary', 'name' => $beneficiary ?? 'Management commission', 'lines' => ['Service commission on rents collected']],
            'facts' => [['Months', $list->count() > 1 ? $month($list->first()->month).' - '.$month($list->last()->month) : $month($first->month)], ['Rents collected', $m($list->sum('rent_total'))], ['Commission due', $m($due)], ['Commission paid', $m($paid)]],
            'columns' => [['Reference', 2.1, 'left'], ['Month', 1.9, 'left'], ['Rents collected', 2.5, 'right'], ['Rate', 1, 'right'], ['Due', 2.1, 'right'], ['Paid', 2.1, 'right'], ['Balance', 2, 'right']],
            'rows' => $list->map(fn ($p) => [
                $p->reference, \Carbon\Carbon::createFromFormat('Y-m', $p->month)->format('M Y'), $m($p->rent_total), $p->rent_total ? round($p->due / $p->rent_total * 100, 2).' %' : '-', $m($p->due), $m($p->amount), $m(max(0, $p->due - $p->amount)),
            ])->all(),
            'summary' => [['Commission due', $m($due), false], ['Amount paid', '- '.$m($paid), false], [$left > 0 ? 'Balance due' : 'Balance', $m($left), true]],
            'sections' => [[
                'title' => 'Calculation per month',
                'columns' => [['Month', 2, 'left'], ['Rents collected', 2.6, 'right'], ['Rate', 1.2, 'right'], ['Commission due', 2.6, 'right'], ['Paid now', 2.4, 'right'], ['Status', 2, 'right']],
                'rows' => $list->map(fn ($p) => [$month($p->month), $m($p->rent_total), $p->rent_total ? round($p->due / $p->rent_total * 100, 2).' %' : '-', $m($p->due), $m($p->amount), $p->amount >= $p->due ? 'Settled' : 'Partial'])->all(),
                'total' => $list->count() > 1 ? ['Total', $m($list->sum('rent_total')), '', $m($due), $m($paid), $left > 0 ? 'Balance '.$m($left) : 'Settled'] : null,
            ]],
            'notes' => [
                ['Basis of calculation', 'Commission is calculated as a percentage of the rents collected from tenants during each month, at the rate of the beneficiary contract in force. Months without a contract use the default management rate.'],
                ['Confirmation', 'This document confirms that the commission above was paid on '.$first->paid_at->format('d/m/Y').'. Each payment carries its own reference, shown in the table.'],
            ],
            'signatures' => ['Paid by', 'Beneficiary'],
        ]]);
    }
}
