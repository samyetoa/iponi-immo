<?php

namespace App\Http\Controllers\Manager;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\ShopStatus;
use App\Http\Controllers\BoutikFlowController;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Shop;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\BillingNotifier;
use App\Services\StringSanitizationService;
use App\Support\Catalog;
use App\Support\Sequence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class InvoiceController extends BoutikFlowController
{
    public function pay(Request $request, string $id): Response
    {
        return $this->page('manager/Billing', 'billing', props: ['invoiceId' => $id, ...$this->catalog($request)]);
    }

    public function index(Request $request): Response
    {
        return $this->page('manager/Billing', 'billing', props: $this->catalog($request));
    }

    /**
     * Issue an invoice for a subscription.
     */
    public function store(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity, BillingNotifier $notifier): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('Record payments'), 403);

        $request->merge(['periodLabel' => $sanitizer->sanitize($request->input('periodLabel'))]);
        if (is_array($request->input('items'))) {
            $request->merge(['items' => array_map(
                fn ($i) => is_array($i) ? [...$i, 'description' => $sanitizer->sanitize($i['description'] ?? null)] : $i,
                $request->input('items'),
            )]);
        }

        $validated = $request->validate([
            'leaseId' => ['required', 'string', 'regex:/^lease-[a-z0-9]+$/'],
            'periodLabel' => ['required', 'string', 'max:100'],
            'dueDate' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ], [], ['leaseId' => 'subscription', 'periodLabel' => 'period', 'dueDate' => 'due date']);

        $lease = $this->leaseFor($request, $validated['leaseId']);
        $due = Carbon::parse($validated['dueDate']);
        $periodStart = $due->copy()->startOfMonth();

        if (Invoice::where('lease_id', $lease->id)->whereDate('period_start', $periodStart)->exists()) {
            throw ValidationException::withMessages(['dueDate' => __('This subscription already has an invoice for that period.')]);
        }

        $total = (int) array_sum(array_column($validated['items'], 'amount'));

        $invoice = DB::transaction(function () use ($validated, $lease, $due, $periodStart, $total, $request) {
            $number = Sequence::invoiceNumber();

            $invoice = Invoice::create([
                'slug' => 'inv-'.Str::after($number, 'INV-'),
                'invoice_number' => $number, 'lease_id' => $lease->id,
                'period_start' => $periodStart, 'period_end' => $periodStart->copy()->endOfMonth(),
                'period_label' => $validated['periodLabel'], 'due_date' => $due, 'amount_due' => $total, 'amount_paid' => 0,
                'status' => $due->isPast() ? InvoiceStatus::Overdue : InvoiceStatus::DueSoon,
                'created_by' => $request->user()->id,
            ]);

            foreach ($validated['items'] as $item) {
                $invoice->items()->create(['description' => $item['description'], 'amount' => $item['amount']]);
            }

            $this->syncShopStatus($lease->shop);

            return $invoice;
        });

        $activity->record('invoice.created', "Issued invoice {$invoice->invoice_number} for shop {$lease->shop->code}", $invoice, [
            'amount_due' => $total, 'due_date' => $due->toDateString(), 'period' => $validated['periodLabel'], 'items' => $validated['items'],
        ]);

        $notifier->notifyInvoice($invoice);

        return back();
    }

    /**
     * Record a payment against an invoice and issue its receipt.
     */
    public function storePayment(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity, BillingNotifier $notifier, Invoice $invoice): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('Record payments'), 403);

        $request->merge([
            'referenceId' => $sanitizer->sanitize($request->input('referenceId')) ?: null,
            'payerPhone' => $sanitizer->sanitize($request->input('payerPhone')) ?: null,
        ]);

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'paymentMethod' => ['required', Rule::enum(PaymentMethod::class)],
            'referenceId' => ['sometimes', 'nullable', 'string', 'max:100'],
            'payerPhone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'collectorId' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
        ], [], ['paymentMethod' => 'payment method', 'referenceId' => 'reference', 'payerPhone' => 'phone number']);

        $invoice->load('lease.shop.zone', 'lease.tenant');
        abort_unless($request->user()->canAccessZone($invoice->lease->shop->zone_id), 403);

        // Only an administrator can record the payment as received by another staff member.
        $receiver = $request->user();
        if ($request->user()->isAdministrator() && ! empty($validated['collectorId'])) {
            $receiver = User::with('role')->whereKey($validated['collectorId'])->where('active', true)
                ->whereDoesntHave('role', fn ($q) => $q->where('name', 'Tenant'))->first();
            if (! $receiver) {
                throw ValidationException::withMessages(['collectorId' => __('Choose an active staff member.')]);
            }
        }

        $result = DB::transaction(function () use ($validated, $invoice, $receiver) {
            // Lock the invoice so two payments cannot both use the same balance.
            $fresh = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $previous = $fresh->balance();

            if ($previous === 0) {
                throw ValidationException::withMessages(['amount' => __('This invoice is already paid.')]);
            }

            $applied = min($previous, (int) $validated['amount']);
            $remaining = $previous - $applied;
            // A double click, a retry or two staff members recording the same money: refuse an identical
            // payment on this invoice from the last two minutes, whoever recorded it.
            $repeat = Receipt::where('invoice_id', $fresh->id)->where('amount_paid', $applied)
                ->where('paid_at', '>=', now()->subMinutes(2))->exists();
            if ($repeat) {
                throw ValidationException::withMessages(['amount' => __('This payment was just recorded. Refresh the page before recording another one.')]);
            }
            // A transaction reference (Mobile Money, bank) pays only once. One payment spread over the same
            // tenant's invoices shares its reference, so only this invoice or another tenant counts as reuse.
            $ref = trim((string) ($validated['referenceId'] ?? ''));
            if ($ref !== '' && ! preg_match('/^BF-\d{6}$/', $ref)) {
                $used = Receipt::where('reference_id', $ref)->where('invoice_id', $fresh->id)->exists()
                    || Payment::where('reference_id', $ref)->where('tenant_id', '!=', $invoice->lease->tenant_id)->exists();
                if ($used) {
                    throw ValidationException::withMessages(['referenceId' => __('This reference has already been used for a payment.')]);
                }
            }
            $method = PaymentMethod::from($validated['paymentMethod']);
            $reference = $validated['referenceId'] ?? 'BF-'.random_int(100000, 999999);
            $phone = $method === PaymentMethod::MobileMoney ? ($validated['payerPhone'] ?? null) : null;

            $fresh->amount_paid += $applied;
            $fresh->status = $remaining === 0 ? InvoiceStatus::Paid : ($fresh->due_date->isPast() ? InvoiceStatus::Overdue : InvoiceStatus::Partial);
            $fresh->save();

            $payment = Payment::create([
                'tenant_id' => $invoice->lease->tenant_id, 'amount' => $applied, 'payment_method' => $method,
                'reference_id' => $reference, 'payer_phone' => $phone, 'paid_at' => now(), 'recorded_by' => $receiver->id,
            ]);

            $receipt = Receipt::create([
                'receipt_number' => Sequence::receiptNumber(), 'payment_id' => $payment->id, 'invoice_id' => $fresh->id,
                'invoice_number' => $fresh->invoice_number, 'shop_code' => $invoice->lease->shop->code,
                'zone_name' => $invoice->lease->shop->zone->name,
                'tenant_business_name' => $invoice->lease->tenant->business_name,
                'tenant_contact_name' => $invoice->lease->tenant->contact_name,
                'period_label' => $fresh->period_label, 'amount_paid' => $applied, 'previous_balance' => $previous,
                'remaining_balance' => $remaining, 'payment_method' => $method, 'reference_id' => $reference,
                'payer_phone' => $phone, 'paid_at' => $payment->paid_at, 'issued_by' => $receiver->id,
            ]);

            $this->syncShopStatus($invoice->lease->shop);

            return [$payment, $receipt, $applied, $remaining];
        });

        [$payment, $receipt, $applied, $remaining] = $result;

        $activity->record('payment.recorded', "Recorded payment of {$applied} FCFA on invoice {$invoice->invoice_number}", $payment, [
            'invoice' => $invoice->invoice_number, 'shop' => $invoice->lease->shop->code, 'tenant' => $invoice->lease->tenant->displayName(),
            'amount' => $applied, 'method' => $payment->payment_method, 'reference' => $payment->reference_id, 'remaining_balance' => $remaining,
        ]);
        $activity->record('receipt.issued', "Issued receipt {$receipt->receipt_number}", $receipt, [
            'invoice' => $invoice->invoice_number, 'amount' => $applied, 'remaining_balance' => $remaining,
        ]);

        $notifier->notifyPayment($receipt);
        $notifier->notifyStaffPayment($receipt, $request->user()->name);

        return back();
    }

    /** The shop's status follows its unpaid invoices: paid, due soon or overdue. */
    private function syncShopStatus(Shop $shop): void
    {
        $unpaid = Invoice::whereHas('lease', fn ($q) => $q->where('shop_id', $shop->id))->whereColumn('amount_paid', '<', 'amount_due')->get();

        $shop->update(['status' => match (true) {
            $unpaid->isEmpty() => ShopStatus::Paid,
            $unpaid->contains(fn (Invoice $i) => $i->due_date->isPast()) => ShopStatus::Overdue,
            default => ShopStatus::DueSoon,
        }]);
    }

    /** Find the lease behind a screen id such as "lease-a01" and check the user may bill it. */
    private function leaseFor(Request $request, string $key): Lease
    {
        $lease = Lease::with('shop')->active()->get()
            ->first(fn (Lease $l) => 'lease-'.strtolower(str_replace('-', '', $l->shop->code)) === $key);

        if (! $lease || ! $request->user()->canAccessZone($lease->shop->zone_id)) {
            throw ValidationException::withMessages(['leaseId' => __('You cannot bill this subscription.')]);
        }

        return $lease;
    }

    /**
     * @return array<string, mixed>
     */
    private function catalog(Request $request): array
    {
        $user = $request->user();

        return [
            'dbZones' => Catalog::zones($user),
            'dbShops' => Catalog::shops($user),
            'dbTenants' => Catalog::tenants($user),
            'dbLeases' => Catalog::leases($user),
            'dbInvoices' => Catalog::invoices($user),
            'dbReceipts' => Catalog::receipts($user),
        ];
    }
}
