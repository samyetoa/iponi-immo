<?php

namespace App\Http\Controllers\Manager;

use App\Enums\ReminderLevel;
use App\Http\Controllers\BoutikFlowController;
use App\Models\CommissionPayment;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\MessageLog;
use App\Models\MessagingProvider;
use App\Models\Receipt;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Response;

class SettingsController extends BoutikFlowController
{
    /** Default values; anything saved in the settings table overrides them. */
    public const DEFAULTS = [
        'app' => ['company' => 'BoutikFlow Property Management', 'currency' => 'FCFA', 'grace' => 5, 'penalty' => 2, 'commission' => 0],
        'notifications' => ['emailReminders' => true, 'remindEveryDays' => 14],
        'pdf' => ['templates' => ['invoice' => 'classic', 'receipt' => 'classic', 'report' => 'classic', 'occupancy' => 'classic', 'collection' => 'classic', 'subscription' => 'classic', 'commission' => 'classic'], 'paper' => 'A4', 'orientation' => 'portrait', 'accent' => '#0071E3', 'showLogo' => true, 'showSignature' => true, 'footer' => 'Thank you for your payment.', 'invoicePrefix' => 'INV', 'receiptPrefix' => 'REC'],
    ];

    public function index(Request $request): Response
    {
        abort_unless($request->user()->isAdministrator(), 403);

        return $this->page('manager/Settings', 'settings', props: [
            'appSettings' => [
                'app' => $this->stored('app'),
                'notifications' => $this->stored('notifications'),
                'pdf' => $this->stored('pdf'),
                'providers' => ['sms' => $this->providerData(MessagingProvider::SMS), 'email' => $this->providerData(MessagingProvider::EMAIL)],
            ],
            'usage' => $this->usage(),
            'samples' => $this->samples(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdministrator(), 403);

        $section = $request->validate(['section' => ['required', 'in:app,notifications,pdf,providers']])['section'];

        $rules = match ($section) {
            'app' => [
                'company' => ['required', 'string', 'max:120'],
                'currency' => ['required', 'in:FCFA,USD,EUR'],
                'grace' => ['required', 'integer', 'min:0', 'max:60'],
                'penalty' => ['required', 'numeric', 'min:0', 'max:100'],
                'commission' => ['required', 'numeric', 'min:0', 'max:100'],
            ],
            'notifications' => [
                'emailReminders' => ['required', 'boolean'],
                'remindEveryDays' => ['required', 'integer', 'min:1', 'max:90'],
            ],
            'pdf' => [
                'templates.invoice' => ['required', 'in:classic,modern,minimal'],
                'templates.receipt' => ['required', 'in:classic,modern,minimal'],
                'templates.report' => ['required', 'in:classic,modern,minimal'],
                'templates.subscription' => ['required', 'in:classic,modern,minimal'],
                'templates.commission' => ['required', 'in:classic,modern,minimal'],
                'templates.occupancy' => ['required', 'in:classic,modern,minimal'],
                'templates.collection' => ['required', 'in:classic,modern,minimal'],
                'paper' => ['required', 'in:A4,A5,Letter'],
                'orientation' => ['required', 'in:portrait,landscape'],
                'accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
                'showLogo' => ['required', 'boolean'],
                'showSignature' => ['required', 'boolean'],
                'footer' => ['nullable', 'string', 'max:200'],
                'invoicePrefix' => ['required', 'alpha_num', 'max:8'],
                'receiptPrefix' => ['required', 'alpha_num', 'max:8'],
            ],
            'providers' => [
                'sms.enabled' => ['required', 'boolean'],
                'sms.monthlyLimit' => ['required', 'integer', 'min:0', 'max:10000000'],
                'email.enabled' => ['required', 'boolean'],
                'email.monthlyLimit' => ['required', 'integer', 'min:0', 'max:10000000'],
            ],
        };

        $data = $request->validate($rules);

        if ($section === 'providers') {
            foreach ([MessagingProvider::SMS, MessagingProvider::EMAIL] as $kind) {
                // Who sends (driver, sender) comes from the server's configuration; the page sets the switch and the limit.
                $provider = MessagingProvider::default($kind) ?? new MessagingProvider(['channel' => $kind, 'is_default' => true, ...$this->connected($kind)]);
                $provider->fill(['enabled' => $data[$kind]['enabled'], 'monthly_limit' => $data[$kind]['monthlyLimit']])->save();
            }
        } else {
            Setting::put($section, array_diff_key($data, ['section' => 1]));
        }

        return back();
    }

    /** Save the switches of automatic invoicing (Invoices page) or automatic reminders (Reminders page). */
    public function automation(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdministrator(), 403);

        $section = $request->validate(['section' => ['required', 'in:billing,reminders']])['section'];
        $data = $request->validate($section === 'billing' ? [
            'auto' => ['required', 'boolean'],
            'dueInDays' => ['required', 'integer', 'min:1', 'max:60'],
        ] : [
            'auto' => ['required', 'boolean'],
            'friendlyAfter' => ['required', 'integer', 'min:1', 'max:365'],
            'firmAfter' => ['required', 'integer', 'gt:friendlyAfter', 'max:365'],
            'finalAfter' => ['required', 'integer', 'gt:firmAfter', 'max:365'],
            'templates' => ['present', 'array:'.implode(',', array_column(ReminderLevel::cases(), 'value'))],
            'templates.*' => ['string', 'max:480'],
        ]);
        Setting::put($section, $data);

        return back();
    }

    /** @return array<string, mixed> */
    private function samples(): array
    {
        $inv = Invoice::with(['items', 'lease.tenant', 'lease.shop.zone'])->latest('id')->first();
        $rec = Receipt::latest('id')->first();
        $lease = $inv?->lease ?? Lease::with(['tenant', 'shop.zone'])->latest('id')->first();
        $fmt = fn ($d) => $d?->format('d/m/Y');

        return [
            'invoice' => $inv ? [
                'number' => $inv->invoice_number, 'tenant' => $inv->lease?->tenant?->displayName(), 'shop' => $inv->lease?->shop?->code,
                'period' => $inv->period_label, 'date' => $fmt($inv->due_date),
                'rows' => $inv->items->map(fn ($i) => ['label' => $i->description, 'amount' => (int) $i->amount])->values(),
                'total' => (int) $inv->amount_due,
            ] : null,
            'receipt' => $rec ? [
                'number' => $rec->receipt_number, 'tenant' => $rec->tenantName(), 'shop' => $rec->shop_code,
                'period' => $rec->period_label, 'date' => $fmt($rec->paid_at),
                'rows' => [['label' => $rec->period_label.' - '.$rec->invoice_number, 'amount' => (int) $rec->amount_paid]],
                'total' => (int) $rec->amount_paid,
            ] : null,
            'subscription' => $lease ? [
                'number' => 'Shop '.$lease->shop?->code, 'tenant' => $lease->tenant?->displayName(), 'landlord' => $lease->shop?->zone?->name,
                'rent' => (int) $lease->monthly_rent, 'deposit' => (int) $lease->security_deposit,
                'start' => $fmt($lease->start_date), 'end' => $fmt($lease->end_date),
            ] : null,
            'commission' => ($com = CommissionPayment::latest('id')->first()) ? [
                'number' => $com->reference, 'tenant' => $com->payer?->name, 'period' => $com->month, 'date' => $fmt($com->paid_at),
                'rows' => [['label' => 'Commission '.$com->month, 'amount' => (int) $com->amount]],
                'total' => (int) $com->amount,
            ] : null,
        ];
    }

    private function stored(string $key): array
    {
        return array_replace_recursive(self::DEFAULTS[$key], (array) Setting::get($key, []));
    }

    /**
     * The provider that really sends on this channel.
     *
     * @return array{driver: string, sender: string}
     */
    private function connected(string $channel): array
    {
        return $channel === MessagingProvider::SMS
            ? ['driver' => (string) config('services.sms.driver', 'log'), 'sender' => (string) config('services.telnyx.from')]
            : ['driver' => (string) config('mail.default'), 'sender' => (string) config('mail.from.address')];
    }

    /** @return array<string, mixed> */
    private function providerData(string $channel): array
    {
        $p = MessagingProvider::default($channel);

        return [
            ...$this->connected($channel), 'enabled' => $p->enabled ?? false,
            'monthlyLimit' => $p->monthly_limit ?? 0,
        ];
    }

    /**
     * Messages sent per channel over the last 6 months, from the message logs, plus the latest messages.
     *
     * @return array<string, mixed>
     */
    private function usage(): array
    {
        $months = collect(range(5, 0))->map(fn (int $i) => Carbon::now()->startOfMonth()->subMonths($i));

        // Every logged attempt is counted, by outcome; the monthly limit only counts what was sent.
        // Counted in one pass, by channel, status and month (the log can hold thousands of rows).
        $counts = [];
        foreach (MessageLog::where('sent_at', '>=', $months->first())->toBase()->get(['channel', 'status', 'sent_at']) as $r) {
            $month = substr((string) $r->sent_at, 0, 7);
            $counts[$r->channel][$r->status][$month] = ($counts[$r->channel][$r->status][$month] ?? 0) + 1;
        }

        $series = fn (string $channel, ?string $status = null) => $months->map(fn (Carbon $m) => $status === null
            ? array_sum(array_map(fn (array $byMonth) => $byMonth[$m->format('Y-m')] ?? 0, $counts[$channel] ?? []))
            : ($counts[$channel][$status][$m->format('Y-m')] ?? 0))->all();

        $channel = fn (string $c) => [
            'series' => $series($c, MessageLog::SENT),
            'failed' => $series($c, MessageLog::FAILED),
            'blocked' => $series($c, MessageLog::BLOCKED),
        ];
        $sms = $channel(MessagingProvider::SMS);
        $email = $channel(MessagingProvider::EMAIL);

        return [
            'months' => $months->map(fn (Carbon $m) => $m->format('Y-m'))->all(),
            'sms' => $sms + ['thisMonth' => end($sms['series']), 'total' => array_sum($sms['series']), 'totalFailed' => array_sum($sms['failed']) + array_sum($sms['blocked'])],
            'email' => $email + ['thisMonth' => end($email['series']), 'total' => array_sum($email['series']), 'totalFailed' => array_sum($email['failed']) + array_sum($email['blocked'])],
            'recent' => MessageLog::latest('sent_at')->latest('id')->limit(100)->get()->map(fn (MessageLog $m) => [
                'id' => $m->id, 'channel' => $m->channel, 'recipient' => $m->recipient, 'subject' => $m->subject,
                'status' => $m->status, 'error' => $m->error, 'at' => $m->sent_at->toIso8601String(),
            ])->all(),
        ];
    }
}
