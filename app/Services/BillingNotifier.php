<?php

namespace App\Services;

use App\Enums\ReminderChannel;
use App\Enums\ReminderLevel;
use App\Mail\BillingEmail;
use App\Mail\PaymentRecorded;
use App\Models\Invoice;
use App\Models\MessagingProvider;
use App\Models\Receipt;
use App\Models\Reminder;
use App\Models\Setting;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\BillingEvent;
use App\Services\Sms\SmsSender;
use App\Support\Automation;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells tenants about what they owe: by email when they gave an email address, otherwise by SMS, never both
 * (Messenger::channelFor). Administrators get SMS, never emails: each payment and each new subscription.
 *
 * - When an invoice is issued, its tenant gets one message (notifyInvoice / notifyPending).
 * - Then, while they still owe money, they get a reminder every REMIND_EVERY_DAYS days counted from the last SMS
 *   sent to them, until the next invoice is issued: that invoice's SMS starts the count again.
 *
 * A tenant with several unpaid invoices, whatever the subscription, gets one SMS with the sum of everything owed,
 * not one per invoice. A failed SMS is not recorded, so the next run tries again.
 */
class BillingNotifier
{
    public const REMIND_EVERY_DAYS = 14;

    /** What zone managers hear about, for the shops of their zones. */
    private const ZONE_MANAGER_KINDS = ['invoice', 'payment', 'reminder'];

    private readonly MessagingGate $gate;

    public function __construct(private readonly SmsSender $sms, ?MessagingGate $gate = null)
    {
        $this->gate = $gate ?? new MessagingGate;
    }

    /**
     * Send the SMS of every invoice issued and not announced yet.
     *
     * @return int SMS sent
     */
    public function notifyPending(?CarbonInterface $today = null): int
    {
        $today = $this->day($today);
        $sent = 0;

        Invoice::whereNull('notified_at')->where('created_at', '<', $today->copy()->addDay())
            ->with('lease.shop', 'lease.tenant.user')->orderBy('id')
            ->each(function (Invoice $invoice) use ($today, &$sent) {
                $sent += (int) $this->notifyInvoice($invoice, $today);
            });

        return $sent;
    }

    /** Text the tenant that this invoice was issued, with the total they owe if it is more than this invoice. */
    public function notifyInvoice(Invoice $invoice, ?CarbonInterface $today = null, bool $tellAdministrators = true): bool
    {
        $today = $this->day($today);
        $invoice->loadMissing('lease.shop', 'lease.tenant.user');
        $tenant = $invoice->lease->tenant;
        $debts = $this->debts($tenant, $today);

        // Paid before anyone was told (or nothing to collect): nothing to announce.
        if ($invoice->balance() === 0) {
            $invoice->update(['notified_at' => $today]);

            return false;
        }

        // Administrators get one SMS per invoice, the first time it is announced (a retry of the tenant's message
        // does not text them again). The first invoice of a new subscription is in the subscription's own SMS.
        $firstTime = ! DB::table('notifications')->where('data', 'like', '%"ref":"staff-invoice-'.$invoice->id.'"%')->exists();
        if ($firstTime && $tellAdministrators) {
            $this->textAdministrators(__('Iponi Immo: invoice :number issued to :tenant for shop :shop (:period), :amount FCFA, due :due.', [
                'number' => $invoice->invoice_number, 'tenant' => $tenant->displayName(), 'shop' => $invoice->lease->shop->code,
                'period' => $invoice->period_label, 'amount' => $this->money($invoice->balance()), 'due' => $invoice->due_date->format('d/m/Y'),
            ]));
        }

        $this->staffInApp([$invoice->lease->shop], 'invoice', __('Invoice :number issued · :tenant', ['number' => $invoice->invoice_number, 'tenant' => $tenant->displayName()]),
            __('Shop :shop · :amount FCFA · due :due', ['shop' => $invoice->lease->shop->code, 'amount' => $this->money($invoice->balance()), 'due' => $invoice->due_date->format('d/m/Y')]),
            'orange', 'staff-invoice-'.$invoice->id);

        $sent = $this->inTenantLocale($tenant, function () use ($invoice, $tenant, $debts) {
            $this->inApp($tenant->user, 'invoice', __('New invoice :number', ['number' => $invoice->invoice_number]),
                __('Shop :shop · :amount FCFA · due :due', ['shop' => $invoice->lease->shop->code, 'amount' => $this->money($invoice->balance()), 'due' => $invoice->due_date->format('d/m/Y')]),
                'orange', 'invoice-'.$invoice->id);

            if (! $this->byEmail($tenant)) {
                $message = __('Iponi Immo: invoice :number for shop :shop (:period), :amount FCFA, due :due.', [
                    'number' => $invoice->invoice_number, 'shop' => $invoice->lease->shop->code, 'period' => $invoice->period_label,
                    'amount' => $this->money($invoice->balance()), 'due' => $invoice->due_date->format('d/m/Y'),
                ]);
                if ($debts->count() > 1) {
                    $message .= ' '.__('Total unpaid: :total FCFA (:count invoices).', ['total' => $this->money($this->owed($debts)), 'count' => $debts->count()]);
                }

                return $this->send($tenant, $message);
            }

            return $this->emailTenant($tenant, new BillingEmail(
                __('Your invoice :number from BoutikFlow', ['number' => $invoice->invoice_number]), 'emails.invoice-issued',
                [
                    'name' => $tenant->displayName(), 'invoice' => $invoice->invoice_number,
                    'shop' => $invoice->lease->shop->code, 'period' => $invoice->period_label, 'amount' => $this->money($invoice->balance()).' FCFA',
                    'due' => $invoice->due_date->format('d/m/Y'), 'total' => $this->money($this->owed($debts)).' FCFA',
                ],
            ));
        });

        if (! $sent) {
            return false;
        }

        $invoice->update(['notified_at' => $today]);

        return true;
    }

    /**
     * Confirm a payment to the tenant: what was received, what is left on that invoice, and the total they still
     * owe on all their invoices (nothing to pay when it is zero). By email when they gave one, otherwise by SMS.
     * Never fails the payment: a gateway error is reported.
     */
    public function notifyPayment(Receipt $receipt): bool
    {
        $receipt->loadMissing('payment.tenant.user', 'invoice');
        $tenant = $receipt->payment->tenant;
        $owed = $this->owed($this->debts($tenant, $this->day(null)));

        return $this->inTenantLocale($tenant, function () use ($receipt, $tenant, $owed) {
            $this->inApp($tenant->user, 'payment', __('Payment received · :receipt', ['receipt' => $receipt->receipt_number]),
                __(':amount FCFA · invoice :invoice', ['amount' => $this->money($receipt->amount_paid), 'invoice' => $receipt->invoice_number]),
                'green', 'receipt-'.$receipt->id);

            if ($this->byEmail($tenant)) {
                return $this->emailTenant($tenant, new PaymentRecorded($receipt, false, $owed));
            }

            $message = __('Iponi Immo: we received your payment of :amount FCFA on :date for invoice :invoice (shop :shop). Receipt :receipt.', [
                'amount' => $this->money($receipt->amount_paid), 'date' => $receipt->paid_at->format('d/m/Y'),
                'invoice' => $receipt->invoice_number, 'shop' => $receipt->shop_code, 'receipt' => $receipt->receipt_number,
            ]);
            $message .= ' '.($receipt->remaining_balance > 0
                ? __('Left to pay on this invoice: :left FCFA.', ['left' => $this->money($receipt->remaining_balance)])
                : __('This invoice is fully paid.'));
            $message .= ' '.($owed > 0
                ? __('Total still unpaid: :total FCFA.', ['total' => $this->money($owed)])
                : __('Thank you, you have nothing left to pay.'));

            return $this->send($tenant, $message);
        });
    }

    /** Tell the staff about a payment: the bell for administrators and the zone's manager, and an SMS to every administrator. */
    public function notifyStaffPayment(Receipt $receipt, ?string $recordedBy = null): void
    {
        // The bell: every administrator, and whoever manages the shop's zone.
        $receipt->loadMissing('invoice.lease.shop');
        $this->staffInApp([$receipt->invoice?->lease?->shop], 'payment', __('Payment recorded · :tenant', ['tenant' => $receipt->tenantName()]),
            __(':amount FCFA · invoice :invoice · :receipt', ['amount' => $this->money($receipt->amount_paid), 'invoice' => $receipt->invoice_number, 'receipt' => $receipt->receipt_number]),
            'green', 'admin-receipt-'.$receipt->id);

        $this->textAdministrators(__('Iponi Immo: payment of :amount FCFA received from :tenant for invoice :invoice (shop :shop). Receipt :receipt.', [
            'amount' => $this->money($receipt->amount_paid), 'tenant' => $receipt->tenantName(), 'invoice' => $receipt->invoice_number,
            'shop' => $receipt->shop_code, 'receipt' => $receipt->receipt_number,
        ]).($recordedBy ? ' '.__('Recorded by :name.', ['name' => $recordedBy]) : ''));
    }

    /** Email the tenant the details of the subscription just recorded, with its first invoice (tenants who gave an email). */
    public function emailLease(Invoice $invoice): void
    {
        $invoice->loadMissing('lease.shop.zone', 'lease.tenant.user');
        $lease = $invoice->lease;
        $shop = $lease->shop;
        $tenant = $lease->tenant;
        $months = max(1, (int) round($invoice->period_start->diffInMonths($invoice->period_end->copy()->addDay())));
        $invoice->loadMissing('items');
        $caution = $invoice->cautionAmount();

        $this->inTenantLocale($tenant, function () use ($invoice, $lease, $shop, $tenant, $months, $caution) {
            $this->inApp($tenant->user, 'lease', __('Subscription registered · shop :shop', ['shop' => $shop->code]),
                __('Rent :rent FCFA per month · from :start to :end', ['rent' => $this->money($lease->monthly_rent), 'start' => $lease->start_date->format('d/m/Y'), 'end' => $lease->end_date->format('d/m/Y')]),
                'green', 'lease-'.$lease->id);

            if (! $this->byEmail($tenant)) {
                return;
            }

            $this->emailTenant($tenant, new BillingEmail(
                __('Your subscription for shop :shop is registered', ['shop' => $shop->code]), 'emails.lease-confirmation',
                [
                    'name' => $tenant->displayName(), 'shop' => $shop->code, 'zone' => $shop->zone->name,
                    'area' => $shop->area_sqm, 'rent' => $this->money($lease->monthly_rent).' FCFA',
                    'cycle' => strtolower(is_object($lease->billing_cycle) ? $lease->billing_cycle->value : (string) $lease->billing_cycle),
                    'start' => $lease->start_date->format('d/m/Y'), 'end' => $lease->end_date->format('d/m/Y'),
                    'deposit' => $this->money($lease->security_deposit).' FCFA', 'caution' => $caution, 'cautionAmount' => $this->money($caution).' FCFA',
                    'cautionMonths' => $lease->monthly_rent > 0 ? round($caution / $lease->monthly_rent, 1) + 0 : 0,
                    'rentAmount' => $this->money($invoice->amount_due - $caution).' FCFA', 'upfront' => $this->money($invoice->amount_due).' FCFA',
                    'months' => $months, 'invoice' => $invoice->invoice_number, 'due' => $invoice->due_date->format('d/m/Y'),
                ],
                fn () => app(InvoicePdf::class)->render($invoice), $invoice->invoice_number.'.pdf',
            ));
        });
    }

    /**
     * Text the key details of the subscription just recorded to the tenant (unless they get the email instead), and
     * tell every administrator by SMS, saying when the tenant is new.
     */
    public function notifyLease(Invoice $invoice, bool $newTenant = false): bool
    {
        $invoice->loadMissing('lease.shop', 'lease.tenant.user');
        $lease = $invoice->lease;
        $tenant = $lease->tenant;

        $this->staffInApp([$lease->shop], 'lease', __('New subscription · :tenant', ['tenant' => $tenant->displayName()]),
            __('Shop :shop · :rent FCFA per month · from :start to :end', [
                'shop' => $lease->shop->code, 'rent' => $this->money($lease->monthly_rent),
                'start' => $lease->start_date->format('d/m/Y'), 'end' => $lease->end_date->format('d/m/Y'),
            ]), 'green', 'staff-lease-'.$lease->id);

        $about = ['tenant' => $tenant->displayName(), 'shop' => $lease->shop->code, 'rent' => $this->money($lease->monthly_rent), 'start' => $lease->start_date->format('d/m/Y')];
        $this->textAdministrators(($newTenant
            ? __('Iponi Immo: new tenant :tenant created, subscribed to shop :shop at :rent FCFA per month from :start.', $about)
            : __('Iponi Immo: new subscription for :tenant, shop :shop at :rent FCFA per month from :start.', $about))
            .' '.__('First invoice :invoice: :amount FCFA, due :due.', [
                'invoice' => $invoice->invoice_number, 'amount' => $this->money($invoice->amount_due), 'due' => $invoice->due_date->format('d/m/Y'),
            ]));

        if ($this->byEmail($tenant)) {
            return false;
        }

        return $this->inTenantLocale($tenant, fn () => $this->send($tenant, __('Iponi Immo: your subscription for shop :shop is registered. Rent :rent FCFA per month, from :start to :end, deposit :deposit FCFA. First invoice :invoice: :amount FCFA, due :due.', [
            'shop' => $lease->shop->code, 'rent' => $this->money($lease->monthly_rent),
            'start' => $lease->start_date->format('d/m/Y'), 'end' => $lease->end_date->format('d/m/Y'),
            'deposit' => $this->money($lease->security_deposit), 'invoice' => $invoice->invoice_number,
            'amount' => $this->money($invoice->amount_due), 'due' => $invoice->due_date->format('d/m/Y'),
        ])));
    }

    /**
     * Remind every tenant who owes money and was last texted REMIND_EVERY_DAYS days ago or more. One SMS and one
     * entry in the reminders log (on their oldest unpaid invoice) per tenant, for the sum of all their debts.
     *
     * @return int SMS sent
     */
    public function sendReminders(?CarbonInterface $today = null): int
    {
        $today = $this->day($today);
        $sent = 0;
        $settings = Automation::reminders();
        if (! $settings['auto']) {
            return 0;
        }
        $every = max(1, (int) (Setting::get('notifications', [])['remindEveryDays'] ?? self::REMIND_EVERY_DAYS));

        $unpaid = Invoice::whereColumn('amount_paid', '<', 'amount_due')->where('created_at', '<', $today->copy()->addDay())
            ->with('lease.shop', 'lease.tenant.user')->orderBy('due_date')->orderBy('id')->get()
            ->groupBy(fn (Invoice $i) => $i->lease->tenant_id);

        foreach ($unpaid as $tenantId => $debts) {
            // An invoice still waiting for its own SMS goes first (notifyPending), the reminder count starts after it.
            $last = $this->lastSms((int) $tenantId);
            if ($last === null || $last->copy()->addDays($every)->gt($today)) {
                continue;
            }

            $tenant = $debts->first()->lease->tenant;
            $previousLocale = App::getLocale();
            App::setLocale($tenant->language ?: config('app.locale'));
            try {
                $oldest = $debts->first();
                $late = max(0, (int) $oldest->due_date->diffInDays($today, false));
                if ($late < $settings['friendlyAfter']) {
                    continue;
                }
                $level = Automation::levelFor($late);
                $total = $this->owed($debts);
                $shops = $debts->map(fn (Invoice $i) => $i->lease->shop->code)->unique()->values()->implode(', ');
                $message = $this->reminderMessage($level, $tenant, $debts->count(), $total, $late, $oldest, $shops);

                // By email to a tenant who gave one (unless email reminders are turned off), otherwise by SMS.
                $useEmail = $this->byEmail($tenant) && (Setting::get('notifications', [])['emailReminders'] ?? true);
                $delivered = $useEmail
                    ? $this->emailTenant($tenant, $this->reminderEmail($level, $tenant, isset($settings['templates'][$level->value]) ? $message : null, [
                        'level' => match ($level) {
                            ReminderLevel::Friendly => 'friendly', ReminderLevel::Firm => 'firm', ReminderLevel::FinalNotice => 'final',
                        },
                        'name' => $tenant->displayName(), 'count' => $debts->count(), 'days' => $late,
                        'total' => $this->money($total).' FCFA', 'invoice' => $oldest->invoice_number,
                        'due' => $oldest->due_date->format('d/m/Y'), 'shops' => $shops,
                    ]))
                    : $this->send($tenant, $message);
                if (! $delivered) {
                    continue;
                }

                $this->inApp($tenant->user, 'reminder', match ($level) {
                    ReminderLevel::Friendly => __('Payment reminder'),
                    ReminderLevel::Firm => __('Payment overdue'),
                    ReminderLevel::FinalNotice => __('Final notice'),
                }, __(':total FCFA unpaid on :count invoice(s) · shop :shops', ['total' => $this->money($total), 'count' => $debts->count(), 'shops' => $shops]),
                    $level === ReminderLevel::Friendly ? 'orange' : 'red');

                $reminder = Reminder::create([
                    'invoice_id' => $oldest->id, 'invoice_number' => $oldest->invoice_number, 'shop_code' => mb_substr($shops, 0, 255),
                    'tenant_name' => $tenant->displayName(), 'channel' => $useEmail ? ReminderChannel::Email : ReminderChannel::Sms, 'level' => $level,
                    'message' => $message, 'amount' => $total, 'sent_at' => $today, 'sent_by' => null,
                ]);
                $sent++;
            } finally {
                App::setLocale($previousLocale);
            }

            $this->staffInApp($debts->map(fn (Invoice $i) => $i->lease->shop), 'reminder', __('Reminder sent · :tenant', ['tenant' => $tenant->displayName()]),
                __(':total FCFA unpaid on :count invoice(s) · shop :shops', ['total' => $this->money($total), 'count' => $debts->count(), 'shops' => $shops]),
                $level === ReminderLevel::Friendly ? 'orange' : 'red', 'staff-reminder-'.$reminder->id);
        }

        return $sent;
    }

    /**
     * A reminder sent by hand from the Reminders page, for one invoice: by SMS and/or email, in the tenant's
     * language, with the level's template (or the manager's own text). Each channel that went out is logged
     * in the reminders table. WhatsApp is not connected, so it is skipped.
     *
     * @param  list<string>  $channels  ReminderChannel values
     * @return list<string> the channels that were actually sent
     */
    public function remindInvoice(Invoice $invoice, ?ReminderLevel $level, array $channels, ?string $message = null, ?User $by = null, ?CarbonInterface $today = null): array
    {
        $today = $this->day($today);
        $invoice->loadMissing('lease.shop', 'lease.tenant.user');
        $tenant = $invoice->lease->tenant;
        $balance = $invoice->balance();
        if ($balance <= 0) {
            return [];
        }

        $late = max(0, (int) $invoice->due_date->diffInDays($today, false));
        $level ??= Automation::levelFor($late);
        $shop = $invoice->lease->shop->code;

        $sent = $this->inTenantLocale($tenant, function () use ($invoice, $tenant, $balance, $late, $level, $channels, $message, $by, $today, $shop) {
            $text = trim((string) $message) !== '' ? trim((string) $message) : $this->reminderMessage($level, $tenant, 1, $balance, $late, $invoice, $shop);
            $sent = [];

            // SMS or email asked: the tenant gets it on their one channel (email if they gave one, otherwise SMS).
            $asked = array_intersect($channels, [ReminderChannel::Sms->value, ReminderChannel::Email->value]) !== [];
            $useEmail = $this->byEmail($tenant);

            if ($asked && ! $useEmail && $this->send($tenant, $text)) {
                $sent[] = ReminderChannel::Sms->value;
            }

            $ownText = trim((string) $message) !== '' || isset(Automation::reminders()['templates'][$level->value]);
            if ($asked && $useEmail && $this->emailTenant($tenant, $this->reminderEmail($level, $tenant, $ownText ? $text : null, [
                'level' => match ($level) {
                    ReminderLevel::Friendly => 'friendly', ReminderLevel::Firm => 'firm', ReminderLevel::FinalNotice => 'final',
                },
                'name' => $tenant->displayName(), 'count' => 1, 'days' => $late,
                'total' => $this->money($balance).' FCFA', 'invoice' => $invoice->invoice_number,
                'due' => $invoice->due_date->format('d/m/Y'), 'shops' => $shop,
            ]))) {
                $sent[] = ReminderChannel::Email->value;
            }

            if ($sent === []) {
                return [];
            }

            $this->inApp($tenant->user, 'reminder', match ($level) {
                ReminderLevel::Friendly => __('Payment reminder'),
                ReminderLevel::Firm => __('Payment overdue'),
                ReminderLevel::FinalNotice => __('Final notice'),
            }, __(':total FCFA unpaid on :count invoice(s) · shop :shops', ['total' => $this->money($balance), 'count' => 1, 'shops' => $shop]),
                $level === ReminderLevel::Friendly ? 'orange' : 'red');

            foreach ($sent as $channel) {
                Reminder::create([
                    'invoice_id' => $invoice->id, 'invoice_number' => $invoice->invoice_number, 'shop_code' => $shop,
                    'tenant_name' => $tenant->displayName(), 'channel' => $channel, 'level' => $level,
                    'message' => $text, 'amount' => $balance, 'sent_at' => $today, 'sent_by' => $by?->id,
                ]);
            }

            return $sent;
        });

        if ($sent !== []) {
            $this->staffInApp([$invoice->lease->shop], 'reminder', __('Reminder sent · :tenant', ['tenant' => $tenant->displayName()]),
                __(':total FCFA unpaid on :count invoice(s) · shop :shops', ['total' => $this->money($balance), 'count' => 1, 'shops' => $shop]),
                $level === ReminderLevel::Friendly ? 'orange' : 'red', 'staff-reminder-'.$invoice->id.'-'.$today->toDateString().'-'.implode('-', $sent));
        }

        return $sent;
    }

    /**
     * The staff side of the bell. Every active administrator hears about everything; a zone manager only about
     * invoices, payments and reminders, and only for shops in a zone they manage. Other staff are not told.
     *
     * @param  iterable<Shop|null>  $shops  the shops the event is about
     */
    private function staffInApp(iterable $shops, string $kind, string $title, string $detail, string $tone, string $ref): void
    {
        $managers = in_array($kind, self::ZONE_MANAGER_KINDS, true)
            ? collect($shops)->filter()->map(fn (Shop $s) => $s->loadMissing('zone')->zone?->manager_id)->filter()->unique()->values()->all()
            : [];

        try {
            User::where('active', true)
                ->where(fn ($q) => $q->whereHas('role', fn ($r) => $r->where('name', 'Administrator'))->orWhereIn('id', $managers))
                ->get()->reject(fn (User $u) => $u->isTenant())
                ->each(fn (User $staff) => $this->inApp($staff, $kind, $title, $detail, $tone, $ref));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The reminder email: the designed one, or just the manager's own text when they wrote it.
     *
     * @param  array<string, mixed>  $data
     */
    private function reminderEmail(ReminderLevel $level, Tenant $tenant, ?string $ownText, array $data): BillingEmail
    {
        $subject = match ($level) {
            ReminderLevel::Friendly => __('A friendly reminder about your BoutikFlow invoice'),
            ReminderLevel::Firm => __('Action needed: your payment is overdue'),
            ReminderLevel::FinalNotice => __('Final notice: immediate payment required'),
        };

        return $ownText === null
            ? new BillingEmail($subject, 'emails.payment-reminder', $data)
            : new BillingEmail($subject, 'emails.notice', ['name' => $tenant->displayName(), 'text' => $ownText]);
    }

    /**
     * Send the tenant their statement: everything billed, paid and still owed, with the unpaid invoices. By email
     * when they gave one, otherwise by SMS, in their language.
     *
     * @return string|null the channel used, null when it could not be sent
     */
    public function sendStatement(Tenant $tenant): ?string
    {
        $tenant->loadMissing('user');

        return $this->inTenantLocale($tenant, function () use ($tenant) {
            $all = Invoice::whereHas('lease', fn ($q) => $q->where('tenant_id', $tenant->id));
            $debts = $this->debts($tenant, $this->day(null));
            $text = __('Your statement on :date: billed :billed FCFA, paid :paid FCFA, left to pay :owed FCFA (:count unpaid invoice(s)).', [
                'date' => now()->format('d/m/Y'), 'billed' => $this->money((int) (clone $all)->sum('amount_due')),
                'paid' => $this->money((int) (clone $all)->sum('amount_paid')), 'owed' => $this->money($this->owed($debts)), 'count' => $debts->count(),
            ]);

            if (! $this->byEmail($tenant)) {
                return $this->send($tenant, 'Iponi Immo: '.$text) ? Messenger::SMS : null;
            }

            $debts->loadMissing('lease.shop');
            $lines = $debts->map(fn (Invoice $i) => __(':invoice · shop :shop · :amount FCFA · due :due', [
                'invoice' => $i->invoice_number, 'shop' => $i->lease->shop->code, 'amount' => $this->money($i->balance()), 'due' => $i->due_date->format('d/m/Y'),
            ]))->implode("\n");
            $sent = $this->emailTenant($tenant, new BillingEmail(__('Your statement from Iponi Immo'), 'emails.notice',
                ['name' => $tenant->displayName(), 'text' => trim($text."\n\n".$lines)]));

            return $sent ? Messenger::EMAIL : null;
        });
    }

    private function reminderMessage(ReminderLevel $level, Tenant $tenant, int $count, int $total, int $late, Invoice $oldest, string $shops): string
    {
        $data = [
            'tenant' => $tenant->displayName(), 'count' => $count, 'total' => $this->money($total), 'days' => $late,
            'invoice' => $oldest->invoice_number, 'shops' => $shops, 'due' => $oldest->due_date->format('d/m/Y'),
        ];

        // The administrator's own text for this level, with its {placeholders} filled in.
        $own = Automation::reminders()['templates'][$level->value] ?? null;
        if ($own !== null) {
            return strtr($own, [
                '{tenant}' => $data['tenant'], '{shop}' => $shops, '{period}' => $oldest->period_label,
                '{days}' => (string) $late, '{amount}' => $data['total'].' FCFA', '{invoice}' => $data['invoice'],
                '{count}' => (string) $count, '{due}' => $data['due'],
            ]);
        }

        return match ($level) {
            ReminderLevel::Friendly => __('Hello :tenant, a reminder from Iponi Immo: you owe :total FCFA on :count unpaid invoice(s) (shop :shops). Oldest: :invoice, due :due. Thank you!', $data),
            ReminderLevel::Firm => __('Dear :tenant, :count invoice(s) for shop :shops are unpaid: :total FCFA in total, the oldest :days days overdue (:invoice). Please pay as soon as possible.', $data),
            ReminderLevel::FinalNotice => __('FINAL NOTICE - :tenant: :total FCFA is unpaid on :count invoice(s) for shop :shops, the oldest :days days overdue (:invoice). Pay immediately to avoid further action on your lease.', $data),
        };
    }

    /**
     * Every issued invoice of the tenant, on any subscription, that still has a balance, oldest due date first.
     *
     * @return Collection<int, Invoice>
     */
    private function debts(Tenant $tenant, CarbonInterface $today): Collection
    {
        return Invoice::whereHas('lease', fn ($q) => $q->where('tenant_id', $tenant->id))
            ->whereColumn('amount_paid', '<', 'amount_due')->where('created_at', '<', $today->copy()->addDay())
            ->orderBy('due_date')->orderBy('id')->get();
    }

    /** @param  Collection<int, Invoice>  $invoices */
    private function owed(Collection $invoices): int
    {
        return (int) $invoices->sum(fn (Invoice $i) => $i->balance());
    }

    /** The last day an SMS about invoices was sent to the tenant: an invoice announcement or a reminder. */
    private function lastSms(int $tenantId): ?CarbonInterface
    {
        $invoice = DB::table('invoices')->join('leases', 'leases.id', '=', 'invoices.lease_id')
            ->where('leases.tenant_id', $tenantId)->max('invoices.notified_at');
        $reminder = DB::table('reminders')->join('invoices', 'invoices.id', '=', 'reminders.invoice_id')
            ->join('leases', 'leases.id', '=', 'invoices.lease_id')->where('leases.tenant_id', $tenantId)->max('reminders.sent_at');

        $last = collect([$invoice, $reminder])->filter()->map(fn ($d) => Carbon::parse($d)->startOfDay())->max();

        return $last;
    }

    /** Put an event in the user's bell. With $ref, the same event is recorded only once. Never fails the caller. */
    private function inApp(?User $user, string $kind, string $title, string $detail, string $tone, ?string $ref = null): void
    {
        if (! $user) {
            return;
        }

        try {
            if ($ref !== null && $user->notifications()->where('data', 'like', '%"ref":"'.$ref.'"%')->exists()) {
                return;
            }
            $user->notify(new BillingEvent($kind, $title, $detail, $tone, $ref));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Whether the tenant is told by email (they gave an email address) rather than by SMS. */
    private function byEmail(Tenant $tenant): bool
    {
        return Messenger::channelFor($tenant->user) === Messenger::EMAIL;
    }

    /** Email a tenant who gave an address (or the test address while PAYMENT_MAIL_TEST_TO is set). Never fails the caller. */
    private function emailTenant(Tenant $tenant, Mailable $mail): bool
    {
        if (! $this->byEmail($tenant)) {
            return false;
        }
        $to = config('services.payment_mail_test_to') ?: $tenant->user->email;

        try {
            $this->gate->send(MessagingProvider::EMAIL, $to, $mail->envelope()->subject, fn () => Mail::to($to)->send($mail));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    /** SMS every active administrator with a phone who keeps SMS alerts on (not the hidden emergency account). Never fails the caller. */
    private function textAdministrators(string $message): void
    {
        User::where('active', true)->where('is_super_admin', false)->where('sms_alerts', true)->whereNotNull('phone')
            ->whereHas('role', fn ($q) => $q->where('name', 'Administrator'))->get()
            ->reject(fn (User $u) => $u->isTenant())
            ->each(function (User $admin) use ($message) {
                try {
                    $this->sms->send($admin->phone, $message);
                } catch (Throwable $e) {
                    report($e);
                }
            });
    }

    private function send(Tenant $tenant, string $message): bool
    {
        $phone = $tenant->user?->phone;
        if (! $phone) {
            return false;
        }

        try {
            $this->sms->send($phone, $message);
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    /** Runs $fn with the app locale set to the tenant's notification language, then restores it. */
    private function inTenantLocale(Tenant $tenant, Closure $fn): mixed
    {
        $previous = App::getLocale();
        App::setLocale($tenant->language ?: config('app.locale'));
        try {
            return $fn();
        } finally {
            App::setLocale($previous);
        }
    }

    private function money(int $amount): string
    {
        return number_format($amount, 0, ',', ' ');
    }

    private function day(?CarbonInterface $date): CarbonInterface
    {
        return ($date ?? now())->copy()->startOfDay();
    }
}
