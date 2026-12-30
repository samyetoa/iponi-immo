<?php

namespace App\Http\Controllers\Manager;

use App\Enums\BillingCycle;
use App\Enums\InvoiceStatus;
use App\Enums\ShopStatus;
use App\Http\Controllers\BoutikFlowController;
use App\Http\Middleware\SetLocale;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Role;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\BillingNotifier;
use App\Services\InvoiceGenerator;
use App\Services\Messenger;
use App\Services\PhoneLoginCode;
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
use Inertia\Inertia;
use Inertia\Response;

class LeaseController extends BoutikFlowController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return $this->page('manager/Leases', 'leases', props: [
            'dbTenants' => Catalog::tenants($user),
            'dbZones' => Catalog::zones($user),
            'dbShops' => Catalog::shops($user),
            'dbLeases' => Catalog::leases($user),
            'dbInvoices' => Catalog::invoices($user),
            'dbReceipts' => Catalog::receipts($user),
        ]);
    }

    /**
     * Rent a shop: creates the subscription (and the tenant account when new) and its first invoice.
     */
    public function store(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity, Messenger $messenger, BillingNotifier $notifier): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('Manage leases'), 403);

        $request->merge([
            'tenantId' => $sanitizer->sanitize($request->input('tenantId')),
            'activity' => $sanitizer->sanitize($request->input('activity')),
            'newTenant' => is_array($request->input('newTenant')) ? array_map(
                fn ($v) => is_string($v) ? $sanitizer->sanitize($v) : $v, $request->input('newTenant'),
            ) : null,
        ]);

        $validated = $request->validate([
            'shopId' => ['required', 'string', 'regex:/^shop-[a-z0-9]+$/'],
            'tenantId' => ['required', 'string', 'max:100', 'regex:/^ten-[a-z0-9-]+$/'],
            'newTenant' => ['sometimes', 'nullable', 'array'],
            'newTenant.businessName' => ['sometimes', 'nullable', 'string', 'max:150'],
            'newTenant.contactName' => ['required_with:newTenant', 'string', 'max:150'],
            // Compared as it is saved (+237...), so "671 17 89 65" and "+237671178965" are the same number.
            'newTenant.phone' => ['required_with:newTenant', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail) {
                if (User::where('phone', PhoneLoginCode::normalizePhone($value))->exists()) {
                    $fail(__('This phone number is already used by another account.'));
                }
            }],
            'newTenant.email' => ['sometimes', 'nullable', 'email', 'max:150', Rule::unique('users', 'email')],
            'newTenant.category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'newTenant.language' => ['required_with:newTenant', Rule::in(SetLocale::SUPPORTED)],
            'activity' => ['required', 'string', 'max:150'],
            'monthlyRent' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'billingCycle' => ['required', Rule::enum(BillingCycle::class)],
            'startDate' => ['required', 'date'],
            'securityDeposit' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'monthsUpfront' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:60'],
        ], [], ['shopId' => 'shop', 'monthlyRent' => 'monthly rent', 'billingCycle' => 'billing cycle', 'startDate' => 'start date', 'securityDeposit' => 'security deposit', 'newTenant.businessName' => 'company', 'newTenant.contactName' => 'tenant name']);

        $shop = Shop::with('zone')->get()
            ->first(fn (Shop $s) => 'shop-'.strtolower(str_replace('-', '', $s->code)) === $validated['shopId']);

        if (! $shop || ! $request->user()->canAccessZone($shop->zone_id)) {
            throw ValidationException::withMessages(['shopId' => __('You cannot rent this shop.')]);
        }

        $tenant = Tenant::where('slug', $validated['tenantId'])->first();
        if (! $tenant && empty($validated['newTenant'])) {
            throw ValidationException::withMessages(['tenantId' => __('Choose a customer or enter a new one.')]);
        }
        // A zone manager only rents to a new customer or to a tenant of their own zones.
        if ($tenant && $request->user()->isZoneManager()
            && ! $tenant->leases()->whereHas('shop', fn ($q) => $q->whereIn('zone_id', $request->user()->accessibleZones()->select('id')))->exists()) {
            throw ValidationException::withMessages(['tenantId' => __('This customer is not a tenant of your zones.')]);
        }

        $start = Carbon::parse($validated['startDate']);
        $months = (int) ($validated['monthsUpfront'] ?? $shop->min_months ?: 1);

        $temporaryPassword = null;
        $lease = DB::transaction(function () use (&$temporaryPassword, $validated, $shop, $tenant, $start, $months, $request, $activity) {
            // Lock the shop row so two requests cannot rent it at once.
            $locked = Shop::whereKey($shop->id)->lockForUpdate()->firstOrFail();
            if ($locked->currentLease()->exists()) {
                throw ValidationException::withMessages(['shopId' => __('This shop already has an active subscription.')]);
            }

            if (! $tenant) {
                $temporaryPassword = Str::password(10, symbols: false);
                $tenant = $this->createTenant($validated['tenantId'], $validated['newTenant'], $start, $temporaryPassword);
            }

            $lease = Lease::create([
                'shop_id' => $shop->id, 'tenant_id' => $tenant->id,
                'activity' => $validated['activity'],
                'monthly_rent' => $validated['monthlyRent'], 'billing_cycle' => $validated['billingCycle'],
                'start_date' => $start, 'end_date' => $start->copy()->addYears(2)->subDay(),
                'security_deposit' => $validated['securityDeposit'], 'status' => 'Active',
            ]);

            $due = $start->copy()->max(now()->startOfDay())->addDays(5);
            $number = Sequence::invoiceNumber();
            $rentTotal = $validated['monthlyRent'] * $months;
            // The caution is paid with the first invoice, on top of the prepaid rent.
            $caution = (int) $validated['securityDeposit'];
            $total = $rentTotal + $caution;
            $invoice = Invoice::create([
                'slug' => 'inv-'.Str::after($number, 'INV-'), 'invoice_number' => $number, 'lease_id' => $lease->id,
                // The prepaid months are the period: the scheduler bills the next one the day after it ends.
                'period_start' => $start->copy()->startOfMonth(), 'period_end' => $start->copy()->startOfMonth()->addMonthsNoOverflow($months)->subDay(),
                'period_label' => InvoiceGenerator::periodLabel($start->copy()->startOfMonth(), $months).($months === 1 ? ' (Initial)' : ' (Upfront)'), 'due_date' => $due,
                'amount_due' => $total, 'amount_paid' => 0, 'status' => InvoiceStatus::DueSoon, 'created_by' => $request->user()->id,
            ]);
            $invoice->items()->create([
                'description' => "Base Rent — Shop {$shop->code} ({$months} month".($months === 1 ? '' : 's').' upfront)',
                'amount' => $rentTotal,
            ]);
            if ($caution > 0) {
                $invoice->items()->create(['description' => "Caution deposit — Shop {$shop->code} (refundable)", 'amount' => $caution]);
            }

            $shop->update(['status' => ShopStatus::DueSoon, 'monthly_rent' => $validated['monthlyRent']]);

            $activity->record('lease.created', "Rented shop {$shop->code} to {$tenant->displayName()}", $lease, [
                'shop' => $shop->code, 'tenant' => $tenant->displayName(), 'monthly_rent' => (int) $validated['monthlyRent'],
                'billing_cycle' => $validated['billingCycle'], 'start_date' => $start->toDateString(), 'security_deposit' => (int) $validated['securityDeposit'],
            ]);
            $activity->record('invoice.created', "Issued invoice {$number} for shop {$shop->code}", $invoice, [
                'amount_due' => $total, 'due_date' => $due->toDateString(), 'period' => $invoice->period_label,
            ]);

            return $lease;
        });

        // The tenant signs in with phone + password, then a code: send them the password once.
        // In the tenant's language; the manager is told whether it went out (if not: Existing tenants > Send sign-in).
        if ($temporaryPassword !== null) {
            $tenant = $lease->tenant;
            $user = $tenant->user;
            $channel = Messenger::channelFor($user);
            $sent = true;
            try {
                $messenger->send($user, __('Your Iponi Immo account', [], $tenant->language ?: null), __('Welcome to Iponi Immo. Sign in with this phone number and the password :password, then change it.', ['password' => $temporaryPassword], $tenant->language ?: null));
                $tenant->update(['sign_in_sent_at' => now()]);
            } catch (\Throwable $e) {
                report($e);
                $sent = false;
            }
            Inertia::flash('welcomeSms', ['name' => $tenant->displayName(), 'phone' => $channel === Messenger::EMAIL ? $user->email : $user->phone, 'channel' => $channel, 'sent' => $sent]);
        }

        // Tell the tenant about the invoice (the upfront months to pay), like the scheduler does for every later one.
        $invoice = $lease->invoices()->latest('id')->first();
        if ($invoice) {
            $notifier->emailLease($invoice);
            $notifier->notifyLease($invoice, $temporaryPassword !== null);
            $notifier->notifyInvoice($invoice, tellAdministrators: false);
        }

        return back();
    }

    /**
     * End the current subscription of a shop and settle the caution: refunded in full when the shop is left in good
     * condition, or reduced by what the damage costs when it is not.
     */
    public function end(Request $request, Shop $shop, StringSanitizationService $sanitizer, ActivityLogService $activity): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('Manage leases'), 403);
        abort_unless($request->user()->canAccessZone($shop->zone_id), 403);

        $request->merge(['note' => $sanitizer->sanitize($request->input('note'))]);
        $validated = $request->validate([
            'condition' => ['required', Rule::in(['good', 'damaged'])],
            'deduction' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000000'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($shop, $validated, $activity) {
            $lease = Lease::where('shop_id', $shop->id)->active()->lockForUpdate()->first();
            if (! $lease) {
                throw ValidationException::withMessages(['condition' => __('This shop has no active subscription.')]);
            }

            $deduction = $validated['condition'] === 'good' ? 0 : (int) ($validated['deduction'] ?? 0);
            if ($deduction > $lease->security_deposit) {
                throw ValidationException::withMessages(['deduction' => __('The deduction cannot be more than the caution held.')]);
            }
            if ($validated['condition'] === 'damaged' && $deduction > 0 && blank($validated['note'] ?? null)) {
                throw ValidationException::withMessages(['note' => __('Describe the damage that justifies the deduction.')]);
            }

            $refund = $lease->security_deposit - $deduction;
            $lease->update([
                'status' => 'Ended', 'ended_at' => now()->toDateString(),
                'deposit_condition' => $validated['condition'], 'deposit_deducted' => $deduction,
                'deposit_refunded' => $refund, 'deposit_note' => $validated['note'] ?? null, 'deposit_settled_at' => now(),
            ]);
            $shop->update(['status' => ShopStatus::Available]);

            $activity->record('lease.ended', "Ended the subscription of shop {$shop->code}: caution ".number_format($refund, 0, '', ' ').' FCFA returned', $lease, [
                'shop' => $shop->code, 'tenant' => $lease->tenant->displayName(), 'condition' => $validated['condition'],
                'caution' => (int) $lease->security_deposit, 'deducted' => $deduction, 'refunded' => $refund,
            ]);
        });

        return back();
    }

    /**
     * A tenant is a user with the Tenant role plus a tenant record; they sign in by phone code, so the password is random.
     *
     * @param  array<string, mixed>  $data
     */
    private function createTenant(string $slug, array $data, Carbon $joined, string $password): Tenant
    {
        $email = $data['email'] ?? null ?: 'tenant-'.Str::after($slug, 'ten-').'@boutikflow.invalid';

        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['newTenant.email' => __('A user with this email already exists.')]);
        }

        $user = User::create([
            'name' => $data['contactName'], 'phone' => PhoneLoginCode::normalizePhone($data['phone']), 'email' => $email,
            'password' => $password, 'role_id' => Role::where('name', 'Tenant')->value('id'),
            'active' => true, 'email_verified_at' => now(),
            // The password texted to them is temporary: they choose their own when they first sign in.
            'must_change_password' => true,
        ]);

        $initials = collect(preg_split('/\s+/', trim($data['contactName'])))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');

        return Tenant::create([
            'slug' => $slug, 'user_id' => $user->id, 'business_name' => $data['businessName'] ?? '', 'contact_name' => $data['contactName'],
            'category' => ($data['category'] ?? null) ?: 'Retail', 'language' => $data['language'], 'joined_date' => $joined,
            'avatar_initials' => $initials ?: 'BT', 'accent_color' => '#0071E3',
        ]);
    }
}
