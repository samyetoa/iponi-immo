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
        $month = fn ($mo) => \Carbon\Carbon::createFromFormat('Y-m', $mo)->locale(app()->getLocale())->translatedFormat('F Y');

        return DocumentPdf::render([[
            'doc' => 'commission', 'title' => __('COMMISSION INVOICE'), 'number' => $list->count() === 1 ? $first->reference : $first->reference.' +'.($list->count() - 1),
            'badge' => [$left > 0 ? __('PARTIAL PAYMENT') : __('PAID'), $left > 0 ? 'amber' : 'green'],
            'meta' => [
                [__('Payment date'), $first->paid_at->format('d/m/Y H:i')], [__('Months covered'), (string) $list->count()],
                [__('Recorded by'), $first->payer->name ?? '-'], [__('Amount paid'), $m($paid)],
            ],
            'from' => ['name' => $app['company'], 'lines' => [__('Management commission statement')]],
            'to' => ['heading' => __('Beneficiary'), 'name' => $beneficiary ?? __('Management commission'), 'lines' => [__('Service commission on rents collected')]],
            'facts' => [[__('Months'), $list->count() > 1 ? $month($list->first()->month).' - '.$month($list->last()->month) : $month($first->month)], [__('Rents collected'), $m($list->sum('rent_total'))], [__('Commission due'), $m($due)], [__('Commission paid'), $m($paid)]],
            'columns' => [[__('Reference'), 2.1, 'left'], [__('Month'), 1.9, 'left'], [__('Rents collected'), 2.5, 'right'], [__('Rate'), 1, 'right'], [__('Due'), 2.1, 'right'], [__('Paid'), 2.1, 'right'], [__('Balance'), 2, 'right']],
            'rows' => $list->map(fn ($p) => [
                $p->reference, \Carbon\Carbon::createFromFormat('Y-m', $p->month)->locale(app()->getLocale())->translatedFormat('M Y'), $m($p->rent_total), $p->rent_total ? round($p->due / $p->rent_total * 100, 2).' %' : '-', $m($p->due), $m($p->amount), $m(max(0, $p->due - $p->amount)),
            ])->all(),
            'summary' => [[__('Commission due'), $m($due), false], [__('Amount paid'), '- '.$m($paid), false], [$left > 0 ? __('Balance due') : __('Balance'), $m($left), true]],
            'sections' => [[
                'title' => __('Calculation per month'),
                'columns' => [[__('Month'), 2, 'left'], [__('Rents collected'), 2.6, 'right'], [__('Rate'), 1.2, 'right'], [__('Commission due'), 2.6, 'right'], [__('Paid now'), 2.4, 'right'], [__('Status'), 2, 'right']],
                'rows' => $list->map(fn ($p) => [$month($p->month), $m($p->rent_total), $p->rent_total ? round($p->due / $p->rent_total * 100, 2).' %' : '-', $m($p->due), $m($p->amount), $p->amount >= $p->due ? __('Settled') : __('Partial')])->all(),
                'total' => $list->count() > 1 ? [__('Total'), $m($list->sum('rent_total')), '', $m($due), $m($paid), $left > 0 ? __('Balance :amount', ['amount' => $m($left)]) : __('Settled')] : null,
            ]],
            'notes' => [
                [__('Basis of calculation'), __('Commission is calculated as a percentage of the rents collected from tenants during each month, at the rate of the beneficiary contract in force. Months without a contract use the default management rate.')],
                [__('Confirmation'), __('This document confirms that the commission above was paid on :date. Each payment carries its own reference, shown in the table.', ['date' => $first->paid_at->format('d/m/Y')])],
            ],
            'signatures' => [__('Paid by'), __('Beneficiary')],
        ]]);
    }
}
