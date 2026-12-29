<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BoutikFlowController;
use App\Models\CommissionBeneficiary;
use App\Mail\BillingEmail;
use App\Services\CommissionPdf;
use App\Models\CommissionPayment;
use App\Models\MessagingProvider;
use App\Services\MessagingGate;
use Illuminate\Support\Facades\Mail;
use Throwable;
use App\Models\Lease;
use App\Models\Setting;
use App\Models\User;
use App\Support\Catalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Collection;
use Inertia\Response;

/**
 * Management commission owed to the administrator(s) who run the properties.
 *
 * Charged per month on every lease running that month, whether or not the tenant has paid:
 * a percentage of the monthly rent agreed when the lease was created.
 */
class CommissionController extends BoutikFlowController
{
    /** @var Collection<int, CommissionBeneficiary> */
    private Collection $people;

    public function index(Request $request): Response
    {
        $this->authorizeAdmin($request);

        $leases = $this->leases();
        $this->people = CommissionBeneficiary::with('user')->get();
        $paid = CommissionPayment::orderBy('id')->get()->groupBy('month');
        $current = Carbon::today()->format('Y-m');
        $first = $leases->min(fn (array $l) => substr($l['start'], 0, 7)) ?? $current;

        $months = [];
        for ($c = Carbon::createFromFormat('Y-m-d', $first.'-01'); $c->format('Y-m') <= $current; $c->addMonth()) {
            $months[] = $this->summary($c->format('Y-m'), $leases, $paid->get($c->format('Y-m'), collect()));
        }

        return $this->page('manager/Commissions', 'commissions', props: [
            ...$this->fullCatalog($request),
            'months' => array_reverse($months),
            'defaultRate' => $this->defaultRate(),
        ]);
    }

    /** Commission report: every month with its beneficiaries, for the charts and totals. */
    public function report(Request $request): Response
    {
        $this->authorizeAdmin($request);

        $leases = $this->leases();
        $this->people = CommissionBeneficiary::with('user')->get();
        $paid = CommissionPayment::orderBy('id')->get()->groupBy('month');
        $current = Carbon::today()->format('Y-m');
        $first = $leases->min(fn (array $l) => substr($l['start'], 0, 7)) ?? $current;

        $months = [];
        for ($c = Carbon::createFromFormat('Y-m-d', $first.'-01'); $c->format('Y-m') <= $current; $c->addMonth()) {
            $months[] = $this->summary($c->format('Y-m'), $leases, $paid->get($c->format('Y-m'), collect()));
        }

        return $this->page('manager/CommissionReport', 'rep-commission', props: [
            ...$this->fullCatalog($request),
            'months' => $months,
            'defaultRate' => $this->defaultRate(),
        ]);
    }

    /** One beneficiary contract: its rate and dates, month by month, and the payments it received. */
    public function reportDetail(Request $request, CommissionBeneficiary $beneficiary): Response
    {
        $this->authorizeAdmin($request);

        $leases = $this->leases();
        $this->people = CommissionBeneficiary::with('user')->get();
        $paid = CommissionPayment::orderBy('paid_at')->orderBy('id')->get()->groupBy('month');
        $current = Carbon::today()->format('Y-m');
        $from = $beneficiary->starts_on->format('Y-m');
        $to = min($beneficiary->ends_on?->format('Y-m') ?? $current, $current);

        $months = [];
        $payments = [];
        for ($c = Carbon::createFromFormat('Y-m-d', $from.'-01'); $c->format('Y-m') <= $to; $c->addMonth()) {
            $m = $c->format('Y-m');
            $rows = $paid->get($m, collect());
            $s = $this->summary($m, $leases, $rows);
            $mine = collect($s['beneficiaries'])->firstWhere('ref', $beneficiary->id);
            if (! $mine) {
                continue;
            }
            $w = $s['commission'] > 0 ? $mine['amount'] / $s['commission'] : 0;
            $months[] = [
                'month' => $m, 'leases' => $s['leases'], 'rentTotal' => $s['rentTotal'], 'rate' => $mine['rate'],
                'amount' => $mine['amount'], 'paid' => $mine['paid'], 'balance' => max(0, $mine['amount'] - $mine['paid']),
                'status' => $mine['amount'] > 0 && $mine['paid'] >= $mine['amount'] ? 'Paid' : ($mine['paid'] > 0 ? 'Partial' : 'Unpaid'),
                'paidAt' => $s['paidAt'], 'closed' => $s['closed'],
            ];
            foreach ($rows as $p) {
                $payments[] = ['id' => $p->id, 'reference' => $p->reference, 'month' => $m, 'amount' => (int) round($p->amount * $w), 'paidAt' => $p->paid_at->toDateString(), 'by' => $p->paid_by ? User::find($p->paid_by)?->name : null];
            }
        }

        $u = $beneficiary->user;

        return $this->page('manager/CommissionReportDetail', 'rep-commission', props: [
            ...$this->fullCatalog($request),
            'contract' => [
                'id' => $beneficiary->id, 'userId' => $u->id, 'name' => $u->name, 'type' => $u->admin_type, 'email' => $u->email, 'phone' => $u->phone,
                'rate' => (float) $beneficiary->rate, 'startsOn' => $beneficiary->starts_on->toDateString(), 'endsOn' => $beneficiary->ends_on?->toDateString(),
            ],
            'months' => array_reverse($months),
            'payments' => array_reverse($payments),
        ]);
    }

    public function show(Request $request, string $month): Response
    {
        $this->authorizeAdmin($request);
        $leases = $this->leases();
        $this->people = CommissionBeneficiary::with('user')->get();
        $payments = CommissionPayment::where('month', $month)->orderBy('paid_at')->orderBy('id')->get();
        $summary = $this->summary($month, $leases, $payments);

        $rows = $leases->filter(fn (array $l) => $this->runs($l, $month))->map(function (array $l) use ($month) {
            [$rate, $commission] = $this->leaseCommission($l, $month);

            return [...$l, 'scheduledRent' => $l['rent'], 'rent' => $this->paidRent($l, $month), 'rate' => $rate, 'commission' => $commission, 'zoneOverride' => $this->monthRate($month) === null && $l['zoneOverride']];
        })->values();

        return $this->page('manager/CommissionDetail', 'commissions', props: [
            ...$this->fullCatalog($request),
            'summary' => $summary,
            'leaseRows' => $rows,
            'zoneTotals' => $rows->groupBy('zone')->map(fn (Collection $g, string $zone) => [
                'zone' => $zone,
                'leases' => $g->count(),
                'rent' => $g->sum('rent'),
                'rate' => $g->first()['rate'],
                'commission' => $g->sum('commission'),
            ])->values(),
            'payments' => $payments->map(fn (CommissionPayment $p) => [
                'id' => $p->id,
                'amount' => (int) $p->amount,
                'paidAt' => $p->paid_at->toDateString(),
                'reference' => $p->reference,
                'by' => $p->paid_by ? User::find($p->paid_by)?->name : null,
            ])->values(),
        ]);
    }

    public function pay(Request $request, string $month): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_if($month >= Carbon::today()->format('Y-m'), 422, 'The month is not over yet.');
        $this->people = CommissionBeneficiary::with('user')->get();

        $payments = CommissionPayment::where('month', $month)->get();
        $s = $this->summary($month, $this->leases(), $payments);
        // Once an instalment exists the month's commission is frozen at that figure.
        $balance = $s['balance'];
        abort_if($balance <= 0, 422, 'This month is already fully paid.');

        $data = $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:'.max(1, $balance)]]);

        $created = CommissionPayment::create([
            'month' => $month,
            'batch' => (string) \Illuminate\Support\Str::uuid(),
            'reference' => \App\Support\Sequence::commissionNumber(),
            'amount' => $data['amount'],
            'due' => $s['commission'],
            'rent_total' => $s['rentTotal'],
            'paid_at' => Carbon::today(),
            'paid_by' => $request->user()->id,
        ]);
        $this->notifyBeneficiaries([[$month, (int) $data['amount'], $s, $created->reference]], $request->user()->name);

        return back();
    }

    /**
     * Each given administrator's commission rates, and what they earned and were paid month by month.
     * Only users with at least one rate appear in the result.
     *
     * @param  list<int|string>  $userIds
     * @return array<string, array<string, mixed>>
     */
    public function statementFor(array $userIds): array
    {
        $this->people = CommissionBeneficiary::with('user')->whereIn('user_id', $userIds)->orderByDesc('starts_on')->get();
        if ($this->people->isEmpty()) {
            return [];
        }

        $leases = $this->leases();
        $paid = CommissionPayment::orderBy('id')->get()->groupBy('month');
        $current = Carbon::today()->format('Y-m');
        $first = $leases->min(fn (array $l) => substr($l['start'], 0, 7)) ?? $current;

        $out = [];
        foreach ($this->people->groupBy('user_id') as $uid => $rates) {
            $out[(string) $uid] = [
                'rates' => $rates->map(fn (CommissionBeneficiary $b) => [
                    'id' => $b->id, 'rate' => (float) $b->rate,
                    'startsOn' => $b->starts_on->toDateString(), 'endsOn' => $b->ends_on?->toDateString(),
                ])->values()->all(),
                'months' => [],
            ];
        }
        for ($c = Carbon::createFromFormat('Y-m-d', $first.'-01'); $c->format('Y-m') <= $current; $c->addMonth()) {
            $m = $c->format('Y-m');
            $s = $this->summary($m, $leases, $paid->get($m, collect()));
            foreach ($s['beneficiaries'] as $b) {
                if ($s['commission'] <= 0) {
                    continue;
                }
                array_unshift($out[(string) $b['id']]['months'], [
                    'month' => $m, 'rate' => $b['rate'], 'amount' => $b['amount'], 'paid' => $b['paid'],
                    'balance' => max(0, $b['amount'] - $b['paid']), 'status' => $s['status'], 'paidAt' => $s['paidAt'],
                ]);
            }
        }

        return $out;
    }

    /** Record a payment (full or partial) towards several finished months at once. */
    public function payMany(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'payments' => ['required', 'array', 'min:1', 'max:60'],
            'payments.*.month' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/', 'distinct', function ($attr, $value, $fail) {
                if ($value >= Carbon::today()->format('Y-m')) {
                    $fail(__('The month is not over yet.'));
                }
            }],
            'payments.*.amount' => ['required', 'integer', 'min:1'],
        ]);

        $this->people = CommissionBeneficiary::with('user')->get();
        $leases = $this->leases();
        $all = CommissionPayment::orderBy('id')->get()->groupBy('month');

        // Check every line first so nothing is saved if one of them is wrong.
        $lines = [];
        foreach ($data['payments'] as $i => $line) {
            $s = $this->summary($line['month'], $leases, $all->get($line['month'], collect()));
            if ($s['balance'] <= 0) {
                throw ValidationException::withMessages(["payments.$i.amount" => "{$line['month']} is already fully paid."]);
            }
            if ($line['amount'] > $s['balance']) {
                throw ValidationException::withMessages(["payments.$i.amount" => "{$line['month']}: the amount is above the balance ({$s['balance']})."]);
            }
            $lines[] = [$line, $s];
        }

        $batch = (string) \Illuminate\Support\Str::uuid();
        $refs = [];
        DB::transaction(function () use ($lines, $request, $batch, &$refs) {
            foreach ($lines as [$line, $s]) {
                $refs[$line['month']] = ($created = CommissionPayment::create([
                    'month' => $line['month'],
                    'batch' => $batch,
                    'reference' => \App\Support\Sequence::commissionNumber(),
                    'amount' => $line['amount'],
                    'due' => $s['commission'],
                    'rent_total' => $s['rentTotal'],
                    'paid_at' => Carbon::today(),
                    'paid_by' => $request->user()->id,
                ]))->reference;
            }
        });
        $this->notifyBeneficiaries(array_map(fn ($l) => [$l[0]['month'], (int) $l[0]['amount'], $l[1], $refs[$l[0]['month']] ?? null], $lines), $request->user()->name);

        return back();
    }

    /**
     * Email each beneficiary named on the paid months to confirm what they received.
     * A failed email never undoes the payment.
     *
     * @param  list<array{0: string, 1: int, 2: array<string, mixed>, 3?: ?string}>  $paid  month, amount applied, month summary before the payment, payment reference
     */
    private function notifyBeneficiaries(array $paid, ?string $recordedBy): void
    {
        $this->people = CommissionBeneficiary::with('user')->get();
        $by = [];
        foreach ($paid as [$month, $amount, $s, $ref]) {
            $total = (float) array_sum(array_column($s['beneficiaries'], 'rate'));
            foreach ($s['beneficiaries'] as $b) {
                $share = $total > 0 ? (int) round($amount * $b['rate'] / $total) : 0;
                if ($share <= 0) {
                    continue;
                }
                $by[$b['id']]['lines'][] = ['ref' => $ref, 'month' => $month, 'rate' => $b['rate'], 'amount' => $share, 'left' => max(0, $b['amount'] - $b['paid'] - $share), 'due' => (int) $b['amount'], 'rentTotal' => (int) ($s['rentTotal'] ?? 0)];
            }
        }

        foreach ($by as $userId => $row) {
            usort($row['lines'], fn ($a, $b) => strcmp($a['month'], $b['month']));
            $user = User::find($userId);
            $to = config('services.payment_mail_test_to') ?: $user?->email;
            if (! $to) {
                continue;
            }
            $money = fn (int $n) => number_format($n, 0, ',', ' ').' FCFA';
            $lines = array_map(fn (array $l) => [
                'ref' => $l['ref'],
                'month' => Carbon::createFromFormat('Y-m-d', $l['month'].'-01')->format('F Y'),
                'rate' => $l['rate'],
                'amount' => $money($l['amount']),
                'left' => $money($l['left']),
                'settled' => $l['left'] <= 0,
            ], $row['lines']);
            $left = (int) array_sum(array_column($row['lines'], 'left'));
            // Subject: the months paid, in French (a long run of months is shortened).
            $names = array_map(fn (array $l) => ucfirst(Carbon::createFromFormat('Y-m-d', $l['month'].'-01')->locale('fr')->translatedFormat('F Y')), $row['lines']);
            $when = count($names) > 3 ? $names[0].' à '.end($names).' ('.count($names).' mois)' : implode(', ', $names);
            $mail = new BillingEmail(($left > 0 ? 'Paiement partiel de commission de service : ' : 'Paiement de commission de service : ').$when, 'emails.commission-paid', [
                'name' => $user->name,
                'lines' => $lines,
                'count' => count($lines),
                'total' => $money((int) array_sum(array_column($row['lines'], 'amount'))),
                'leftTotal' => $left > 0 ? $money($left) : null,
                'recordedBy' => $recordedBy,
                'paidAt' => now()->format('d/m/Y'),
            ],
                // The PDF receipt carries this beneficiary's own share of each month.
                fn () => app(CommissionPdf::class)->render(array_map(function (array $l) use ($recordedBy) {
                    $p = new CommissionPayment(['month' => $l['month'], 'reference' => $l['ref'], 'amount' => $l['amount'], 'due' => $l['due'], 'rent_total' => $l['rentTotal'], 'paid_at' => now()]);

                    return $p->setRelation('payer', new User(['name' => $recordedBy]));
                }, $row['lines']), $user->name),
                ($row['lines'][0]['ref'] ?? 'commission').'.pdf',
            );
            try {
                (new MessagingGate)->send(MessagingProvider::EMAIL, $to, $mail->envelope()->subject, fn () => Mail::to($to)->send($mail));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->isAdministrator(), 403);
    }

    /** Read once per request: the month summaries ask for it many times. */
    private ?float $defaultRate = null;

    private function defaultRate(): float
    {
        return $this->defaultRate ??= (float) (Setting::get('app', [])['commission'] ?? 0);
    }

    /**
     * Every lease with the commission it earns each month it runs.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function leases(): Collection
    {
        $default = $this->defaultRate();

        // Every lease with every invoice: cached between page loads while the data is unchanged (see Catalog::shared()).
        return collect(Catalog::shared('commission-leases', fn () => Lease::with(['shop.zone', 'tenant', 'invoices.items'])->orderBy('start_date')->get()->map(function (Lease $l) use ($default) {
            $override = $l->shop->zone->commission_rate;
            $rate = $override !== null ? (float) $override : $default;

            return [
                'id' => $l->id,
                'shop' => $l->shop->code,
                'zone' => $l->shop->zone->name,
                'zoneOverride' => $override !== null,
                'tenant' => $l->tenant->business_name,
                'rent' => (int) $l->monthly_rent,
                'rate' => $rate,
                // Commission is only earned on rent that has actually been paid, month by month (caution is refundable, so it never counts).
                'paidByMonth' => $l->invoices->groupBy(fn (\App\Models\Invoice $i) => $i->due_date->format('Y-m'))
                    ->map(fn (Collection $g) => (int) $g->sum(fn (\App\Models\Invoice $i) => min((int) $i->amount_paid, max(0, (int) $i->amount_due - $i->cautionAmount()))))->all(),
                'commission' => (int) round($l->monthly_rent * $rate / 100),
                'start' => $l->start_date->toDateString(),
                'end' => $l->end_date->toDateString(),
                'until' => ($l->ended_at ?? $l->end_date)->toDateString(),
                'status' => $l->status instanceof \BackedEnum ? $l->status->value : (string) $l->status,
            ];
        })->values()->all()));
    }

    /** @return Collection<int, CommissionBeneficiary> */
    private function activeFor(string $month): Collection
    {
        return ($this->people ?? collect())->filter(fn (CommissionBeneficiary $b) => $b->starts_on->format('Y-m') <= $month
            && ($b->ends_on === null || $month <= $b->ends_on->format('Y-m')))->values();
    }

    /**
     * The commission rate the month's beneficiaries have been given for that month (their rates add up),
     * or null when nobody is assigned and the general / zone rate applies.
     */
    private function monthRate(string $month): ?float
    {
        $active = $this->activeFor($month);

        return $active->isEmpty() ? null : (float) $active->sum(fn (CommissionBeneficiary $b) => (float) $b->rate);
    }

    /** Commission one lease earns in a month: the beneficiaries' rate if any, otherwise its own rate. */
    private function leaseCommission(array $l, string $month): array
    {
        $rate = $this->monthRate($month) ?? $l['rate'];

        return [$rate, (int) round($this->paidRent($l, $month) * $rate / 100)];
    }

    /** Rent actually paid on this lease's bills of the month. */
    private function paidRent(array $l, string $month): int
    {
        return (int) ($l['paidByMonth'][$month] ?? 0);
    }

    /**
     * Administrators whose period covers the month. Each earns their own rate on the month's rents;
     * what has been paid is split between them in proportion to those rates.
     *
     * @return list<array<string, mixed>>
     */
    private function beneficiaries(string $month, int $commission, int $paid): array
    {
        $active = $this->activeFor($month);
        $total = (float) $active->sum(fn (CommissionBeneficiary $b) => (float) $b->rate);

        return $active->map(function (CommissionBeneficiary $b) use ($commission, $paid, $total) {
            $w = $total > 0 ? (float) $b->rate / $total : 0;
            $amount = (int) round($commission * $w);

            return [
                'ref' => $b->id,
                'id' => $b->user_id,
                'startsOn' => $b->starts_on->toDateString(),
                'endsOn' => $b->ends_on?->toDateString(),
                'name' => $b->user->name,
                'type' => $b->user->admin_type,
                'rate' => (float) $b->rate,
                'amount' => $amount,
                'paid' => min($amount, (int) round($paid * $w)),
            ];
        })->all();
    }

    /** @param array<string, mixed> $l */
    private function runs(array $l, string $month): bool
    {
        return substr($l['start'], 0, 7) <= $month && $month <= substr($l['until'], 0, 7);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $leases
     * @param  Collection<int, CommissionPayment>  $payments
     * @return array<string, mixed>
     */
    private function summary(string $month, Collection $leases, Collection $payments): array
    {
        $running = $leases->filter(fn (array $l) => $this->runs($l, $month));
        $rent = (int) $running->sum(fn (array $l) => $this->paidRent($l, $month));
        $started = $payments->isNotEmpty();

        // Frozen at the figure of the latest instalment so past months do not move.
        $live = (int) $running->sum(fn (array $l) => $this->leaseCommission($l, $month)[1]);
        $commission = $started ? max((int) $payments->last()->due, $live) : $live;
        $paid = (int) $payments->sum('amount');
        $balance = max(0, $commission - $paid);

        return [
            'month' => $month,
            'leases' => $running->count(),
            'rentTotal' => $started ? max((int) $payments->last()->rent_total, $rent) : $rent,
            'commission' => $commission,
            'paid' => $paid,
            'balance' => $balance,
            // Share of the month's rent taken as commission.
            'rate' => $rent > 0 ? round($commission / $rent * 100, 2) : ($this->monthRate($month) ?? $this->defaultRate()),
            'status' => $commission > 0 && $paid >= $commission ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid'),
            'paidAt' => $started ? $payments->last()->paid_at->toDateString() : null,
            'closed' => $month < Carbon::today()->format('Y-m'),
            'beneficiaries' => $this->beneficiaries($month, $commission, $paid),
        ];
    }
}
