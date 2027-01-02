<?php

namespace App\Services;

use App\Enums\BillingCycle;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Enums\ShopStatus;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Sequence;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Enters tenants who rented before Iponi Immo: their shop, subscription and what they still owe.
 *
 * Nothing is billed for the past: billing starts the month after the lease ends ("paidUpTo"). A debt becomes ONE invoice of kind
 * "opening" (the opening balance), followed, reminded and paid like any invoice. No SMS is sent; sign-in details
 * are texted later from the Existing tenants page.
 *
 * Rows are checked all together first; if one is wrong nothing is saved (errors are keyed rows.N.field).
 */
class ExistingTenantImporter
{
    public const LABEL = 'Opening balance – before Iponi Immo';

    public function __construct(private InvoiceGenerator $billing, private ActivityLogService $activity) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<Lease>
     */
    public function import(array $rows, User $by): array
    {
        $plans = $this->check($rows);

        return DB::transaction(function () use ($plans, $by) {
            $tenantsByPhone = [];
            $leases = [];
            foreach ($plans as $plan) {
                $tenant = $plan['tenant'] ?? ($tenantsByPhone[$plan['phone']] ??= $this->createTenant($plan));
                $leases[] = $this->createLease($plan, $tenant, $by);
            }

            return $leases;
        });
    }

    /**
     * Correct anything recorded for an existing tenant: their details, shop, subscription and old debt.
     *
     * Money already received is never lost: the old debt cannot go below what was paid on it, and once an invoice
     * billed by the app has been paid, the billing dates and cycle are fixed. Unpaid app invoices that follow the
     * last paid one are issued again from the corrected terms.
     *
     * @param  array<string, mixed>  $row
     */
    public function update(Lease $lease, array $row, User $by): void
    {
        DB::transaction(function () use ($lease, $row, $by) {
            $lease = Lease::with(['shop', 'tenant.user'])->whereKey($lease->id)->lockForUpdate()->firstOrFail();
            $tenant = $lease->tenant;
            $user = $tenant->user;
            $oldShop = $lease->shop;
            $errors = [];
            $fail = function (string $field, string $message) use (&$errors) {
                $errors[$field][] = $message;
            };
            $text = fn (string $key, int $max = 150) => Str::limit(trim(strip_tags((string) ($row[$key] ?? ''))), $max, '');

            $code = strtoupper($text('shopCode', 30));
            $shop = Shop::whereRaw("upper(replace(code, ' ', '')) = ?", [str_replace(' ', '', $code)])->lockForUpdate()->first();
            if (! $shop) {
                $fail('shopCode', __('Shop :code was not found.', ['code' => $code ?: '?']));
            } elseif ($shop->id !== $oldShop->id && $lease->status === LeaseStatus::Active && $shop->currentLease()->exists()) {
                $fail('shopCode', __('Shop :code already has an active subscription.', ['code' => $shop->code]));
            }

            $name = $text('contactName', 120);
            if ($name === '') {
                $fail('contactName', __('Enter the tenant name.'));
            }
            $phone = PhoneLoginCode::normalizePhone($text('phone', 30));
            if ($user) {
                if (strlen(preg_replace('/\D/', '', $phone)) < 11) {
                    $fail('phone', __('Enter a valid phone number.'));
                } elseif (User::where('phone', $phone)->whereKeyNot($user->id)->exists()) {
                    $fail('phone', __('This phone number is already used by another account.'));
                }
            }
            $email = $text('email', 150);
            if ($user && $email !== '' && (! filter_var($email, FILTER_VALIDATE_EMAIL) || User::where('email', $email)->whereKeyNot($user->id)->exists())) {
                $fail('email', __('This email is not valid or is already used.'));
            }

            $rent = self::amount($row['monthlyRent'] ?? null);
            if ($rent === null || $rent < 1) {
                $fail('monthlyRent', __('Enter the monthly rent.'));
            }
            $debt = self::amount($row['oldDebt'] ?? 0) ?? -1;
            if ($debt < 0) {
                $fail('oldDebt', __('Enter the old debt as a number (0 if none).'));
            }
            $caution = self::amount($row['caution'] ?? 0) ?? -1;
            if ($caution < 0) {
                $fail('caution', __('Enter the caution as a number (0 if none).'));
            }
            $cycle = self::cycle($text('billingCycle', 20));
            if (! $cycle) {
                $fail('billingCycle', __('Billing cycle must be Monthly, Quarterly or Yearly.'));
            }
            $end = self::month($text('paidUpTo', 20));
            if (! $end) {
                $fail('paidUpTo', __('Enter the month the lease ends.'));
            }
            // An unchanged end of lease leaves billing where it was; a corrected one moves it.
            $sameEnd = $end && $end->isSameDay($lease->recordedEnd());
            $paidUpTo = $sameEnd || ! $end ? $lease->billed_until->copy() : self::paidThrough($end);
            $typed = $text('startDate', 20);
            $start = $typed !== '' ? self::date($typed) : $lease->start_date->copy();
            if ($typed === '' && $end) {
                $stand = $lease->created_at->copy()->startOfDay()->startOfMonth();
                $start = $lease->startUnknown() ? $stand->min($end->copy()->startOfMonth()) : $start->min($end->copy()->startOfMonth());
            }
            if ($typed !== '' && (! $start || $start->gt(now()->startOfDay()))) {
                $fail('startDate', __('Enter the real start date (not in the future).'));
            }

            $opening = $lease->invoices()->where('kind', 'opening')->first();
            $due = $text('debtDueDate', 20) === '' ? ($opening?->due_date ?? now()->startOfDay()) : self::date($text('debtDueDate', 20));
            if (! $due) {
                $fail('debtDueDate', __('Enter a valid due date for the old debt.'));
            }
            $hasMoney = fn (Invoice $i) => $i->amount_paid > 0 || Receipt::where('invoice_id', $i->id)->exists();
            if ($opening && $debt >= 0 && $hasMoney($opening) && ($debt === 0 || $debt < $opening->amount_paid)) {
                $fail('oldDebt', __('Money was already received on this debt: it cannot be lower than :a FCFA.', ['a' => number_format(max(1, $opening->amount_paid), 0, '.', ' ')]));
            }

            $billed = $lease->invoices()->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', '!=', 'opening'))->orderBy('period_start')->get();
            $lastPaid = $billed->filter($hasMoney)->last();
            if ($lastPaid) {
                $locked = __('A rent invoice was already paid, so this cannot change.');
                if ($cycle && $cycle !== $lease->billing_cycle) {
                    $fail('billingCycle', $locked);
                }
                if ($typed !== '' && $start && ! $start->isSameDay($lease->start_date)) {
                    $fail('startDate', $locked);
                }
                if ($end && ! $sameEnd) {
                    $fail('paidUpTo', $locked);
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $rebill = $rent !== (int) $lease->monthly_rent || $cycle !== $lease->billing_cycle || $shop->id !== $oldShop->id
                || ! $start->isSameDay($lease->start_date) || ! $paidUpTo->isSameDay($lease->billed_until);

            if ($rebill) {
                $billed->filter(fn (Invoice $i) => ! $lastPaid || $i->period_start->gt($lastPaid->period_end))
                    ->each(fn (Invoice $i) => $i->delete());
            }

            if ($tenant->joined_date && Carbon::parse($tenant->joined_date)->isSameDay($lease->start_date)) {
                $tenant->joined_date = $start;
            }
            $tenant->fill(['business_name' => $text('businessName', 120), 'contact_name' => $name, 'language' => $text('language', 5) === 'en' ? 'en' : 'fr'])->save();
            if ($user) {
                $placeholder = str_ends_with((string) $user->email, User::NO_EMAIL_DOMAIN)
                    ? $user->email : 'tenant-'.Str::lower(Str::random(10)).'@boutikflow.invalid';
                $user->update(['name' => $name, 'phone' => $phone, 'email' => $email !== '' ? $email : $placeholder]);
            }

            $lease->update([
                'shop_id' => $shop->id, 'activity' => $text('activity') ?: null, 'monthly_rent' => $rent, 'billing_cycle' => $cycle,
                'start_date' => $start, 'end_date' => $end, 'billed_until' => $paidUpTo, 'security_deposit' => $caution,
            ]);
            if ($lease->status === LeaseStatus::Active) {
                $shop->update(['monthly_rent' => $rent]);
            }

            if ($debt === 0) {
                $opening?->delete();
            } else {
                $paid = (int) ($opening?->amount_paid ?? 0);
                $values = [
                    'period_start' => $start->copy()->startOfMonth(), 'period_end' => $paidUpTo, 'due_date' => $due,
                    'amount_due' => $debt,
                    'status' => match (true) {
                        $paid >= $debt => InvoiceStatus::Paid,
                        $due->lte(now()->startOfDay()) => InvoiceStatus::Overdue,
                        $paid > 0 => InvoiceStatus::Partial,
                        default => InvoiceStatus::DueSoon,
                    },
                ];
                if ($opening) {
                    $opening->update($values);
                } else {
                    $number = Sequence::invoiceNumber();
                    $opening = Invoice::create($values + [
                        'slug' => 'inv-'.Str::after($number, 'INV-'), 'invoice_number' => $number, 'lease_id' => $lease->id,
                        'kind' => 'opening', 'period_label' => self::LABEL, 'amount_paid' => 0, 'created_by' => $by->id,
                    ]);
                }
                $note = $text('note', 200);
                $opening->items()->delete();
                $opening->items()->create([
                    'description' => "Opening balance — Shop {$shop->code} (before Iponi Immo)".($note !== '' ? ": {$note}" : ''),
                    'amount' => $debt,
                ]);
            }

            if ($rebill && $lease->status === LeaseStatus::Active) {
                $this->billing->generateFor($lease);
            }
            $this->billing->syncShopStatus($shop);
            if ($shop->id !== $oldShop->id && ! $oldShop->currentLease()->exists()) {
                $oldShop->update(['status' => ShopStatus::Available]);
            }
            $this->activity->record('lease.corrected', "Edited existing tenant {$tenant->displayName()} in shop {$shop->code}", $lease, [
                'shop' => $shop->code, 'tenant' => $tenant->displayName(), 'monthly_rent' => $rent,
                'paid_up_to' => $paidUpTo->toDateString(), 'opening_balance' => $debt, 'caution' => $caution,
            ], $by);
        });
    }

    /**
     * Validate and normalise every row, or throw with all the errors at once.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function check(array $rows): array
    {
        $errors = [];
        $plans = [];
        $shopsSeen = [];
        $newTenants = [];
        $today = now()->startOfDay();

        foreach (array_values($rows) as $i => $row) {
            $fail = function (string $field, string $message) use (&$errors, $i) {
                $errors["rows.{$i}.{$field}"][] = $message;
            };
            $text = fn (string $key, int $max = 150) => Str::limit(trim(strip_tags((string) ($row[$key] ?? ''))), $max, '');

            // Shop: must exist and be free.
            $code = strtoupper($text('shopCode', 30));
            $shop = $code === '' ? null : Shop::whereRaw("upper(replace(code, ' ', '')) = ?", [str_replace(' ', '', $code)])->first();
            if (! $shop) {
                $fail('shopCode', __('Shop :code was not found.', ['code' => $code ?: '?']));
            } elseif ($shop->currentLease()->exists()) {
                $fail('shopCode', __('Shop :code already has an active subscription.', ['code' => $shop->code]));
            } elseif (isset($shopsSeen[$shop->id])) {
                $fail('shopCode', __('Shop :code appears twice.', ['code' => $shop->code]));
            }
            if ($shop) {
                $shopsSeen[$shop->id] = true;
            }

            // Tenant: an existing one (chosen, or found by phone), or a new one.
            $tenant = null;
            $phone = PhoneLoginCode::normalizePhone($text('phone', 30));
            if ($slug = $text('tenantId', 100)) {
                $tenant = Tenant::where('slug', $slug)->first();
                if (! $tenant) {
                    $fail('tenantId', __('This tenant was not found.'));
                }
            } else {
                if (strlen(preg_replace('/\D/', '', $phone)) < 11) {
                    $fail('phone', __('Enter a valid phone number.'));
                } elseif ($user = User::where('phone', $phone)->first()) {
                    $tenant = $user->tenant;
                    if (! $tenant) {
                        $fail('phone', __('This phone number belongs to a staff account.'));
                    }
                } elseif (isset($newTenants[$phone]) && $newTenants[$phone] !== mb_strtolower($text('contactName'))) {
                    $fail('phone', __('This phone number is already used for another tenant in this list.'));
                }
                if (! $tenant && $text('contactName') === '') {
                    $fail('contactName', __('Enter the tenant name.'));
                }
                $email = $text('email', 150);
                if (! $tenant && $email !== '' && (! filter_var($email, FILTER_VALIDATE_EMAIL) || User::where('email', $email)->exists())) {
                    $fail('email', __('This email is not valid or is already used.'));
                }
                if (! $tenant && $phone !== '') {
                    $newTenants[$phone] = mb_strtolower($text('contactName'));
                }
            }

            // Money and dates.
            $rent = self::amount($row['monthlyRent'] ?? null);
            if ($rent === null || $rent < 1) {
                $fail('monthlyRent', __('Enter the monthly rent.'));
            }
            $debt = self::amount($row['oldDebt'] ?? 0) ?? -1;
            if ($debt < 0) {
                $fail('oldDebt', __('Enter the old debt as a number (0 if none).'));
            }
            $caution = self::amount($row['caution'] ?? 0) ?? -1;
            if ($caution < 0) {
                $fail('caution', __('Enter the caution as a number (0 if none).'));
            }
            $cycle = self::cycle($text('billingCycle', 20));
            if (! $cycle) {
                $fail('billingCycle', __('Billing cycle must be Monthly, Quarterly or Yearly.'));
            }
            // "paidUpTo" is the end of the lease: rent counts as paid until then.
            $end = self::month($text('paidUpTo', 20));
            if (! $end) {
                $fail('paidUpTo', __('Enter the month the lease ends.'));
            }
            // When the tenant moved in is rarely known: without it, this month (or the end of lease if earlier).
            $typed = $text('startDate', 20);
            $start = $typed === '' ? $end?->copy()->startOfMonth()->min($today->copy()->startOfMonth()) : self::date($typed);
            if ($typed !== '' && (! $start || $start->gt($today))) {
                $fail('startDate', __('Enter the real start date (not in the future).'));
            } elseif ($typed !== '' && $end && $end->lt($start->copy()->startOfMonth()->subDay())) {
                $fail('paidUpTo', __('The end of lease cannot be before the start date.'));
            }
            $due = $text('debtDueDate', 20) === '' ? $today->copy() : self::date($text('debtDueDate', 20));
            if (! $due) {
                $fail('debtDueDate', __('Enter a valid due date for the old debt.'));
            }
            $language = in_array($text('language', 5), ['en', 'fr'], true) ? $text('language', 5) : 'fr';

            $plans[] = [
                'shop' => $shop, 'tenant' => $tenant, 'phone' => $phone,
                'businessName' => $text('businessName'), 'contactName' => $text('contactName'), 'email' => $text('email', 150),
                'language' => $language, 'activity' => $text('activity') ?: null, 'rent' => $rent, 'cycle' => $cycle,
                'start' => $start, 'end' => $end, 'paidUpTo' => $end ? self::paidThrough($end) : null, 'debt' => max(0, $debt), 'due' => $due,
                'note' => $text('note', 200), 'caution' => max(0, $caution),
            ];
        }

        if ($rows === []) {
            $errors['rows'][] = __('Add at least one tenant.');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $plans;
    }

    /** @param  array<string, mixed>  $plan */
    private function createTenant(array $plan): Tenant
    {
        $slug = 'ten-'.(Str::slug($plan['contactName']) ?: 'tenant').'-'.Str::lower(Str::random(5));
        $user = User::create([
            'name' => $plan['contactName'], 'phone' => $plan['phone'],
            'email' => $plan['email'] ?: 'tenant-'.Str::after($slug, 'ten-').'@boutikflow.invalid',
            // Nobody knows this password: "Send sign-in details" texts them a new one.
            'password' => Str::password(16), 'role_id' => Role::where('name', 'Tenant')->value('id'),
            'active' => true, 'email_verified_at' => now(), 'must_change_password' => true,
        ]);
        $initials = collect(preg_split('/\s+/', $plan['contactName']))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');

        return Tenant::create([
            'slug' => $slug, 'user_id' => $user->id, 'business_name' => $plan['businessName'], 'contact_name' => $plan['contactName'],
            'category' => 'Retail', 'language' => $plan['language'], 'joined_date' => $plan['start'],
            'avatar_initials' => $initials ?: 'BT', 'accent_color' => '#0071E3',
        ]);
    }

    /** @param  array<string, mixed>  $plan */
    private function createLease(array $plan, Tenant $tenant, User $by): Lease
    {
        /** @var Shop $shop */
        $shop = Shop::whereKey($plan['shop']->id)->lockForUpdate()->firstOrFail();
        if ($shop->currentLease()->exists()) {
            throw ValidationException::withMessages(['rows' => __('Shop :code already has an active subscription.', ['code' => $shop->code])]);
        }

        $lease = Lease::create([
            'shop_id' => $shop->id, 'tenant_id' => $tenant->id, 'activity' => $plan['activity'],
            'monthly_rent' => $plan['rent'], 'billing_cycle' => $plan['cycle'], 'start_date' => $plan['start'],
            'end_date' => $plan['end'], 'billed_until' => $plan['paidUpTo'],
            'security_deposit' => $plan['caution'], 'status' => LeaseStatus::Active,
        ]);
        $shop->update(['monthly_rent' => $plan['rent']]);

        if ($plan['debt'] > 0) {
            $number = Sequence::invoiceNumber();
            $invoice = Invoice::create([
                'slug' => 'inv-'.Str::after($number, 'INV-'), 'invoice_number' => $number, 'lease_id' => $lease->id, 'kind' => 'opening',
                'period_start' => $plan['start']->copy()->startOfMonth(), 'period_end' => $plan['paidUpTo'],
                'period_label' => self::LABEL, 'due_date' => $plan['due'], 'amount_due' => $plan['debt'], 'amount_paid' => 0,
                'status' => $plan['due']->lte(now()->startOfDay()) ? InvoiceStatus::Overdue : InvoiceStatus::DueSoon,
                'created_by' => $by->id,
            ]);
            $invoice->items()->create([
                'description' => "Opening balance — Shop {$shop->code} (before Iponi Immo)".($plan['note'] ? ": {$plan['note']}" : ''),
                'amount' => $plan['debt'],
            ]);
        }

        $this->billing->syncShopStatus($shop);
        $this->activity->record('lease.imported', "Entered existing tenant {$tenant->displayName()} in shop {$shop->code}", $lease, [
            'shop' => $shop->code, 'tenant' => $tenant->displayName(), 'monthly_rent' => $plan['rent'],
            'paid_up_to' => $plan['paidUpTo']->toDateString(), 'opening_balance' => $plan['debt'], 'caution' => $plan['caution'],
        ], $by);

        return $lease;
    }

    /**
     * Rent counts as paid until the end of lease. If that is already past, what was owed is in the old debt, so the
     * app starts billing next month: never back-dated invoices.
     */
    private static function paidThrough(CarbonInterface $end): CarbonInterface
    {
        return $end->copy()->max(now()->endOfMonth()->startOfDay());
    }

    /** "60 000", "60.000", "60000 FCFA" → 60000; empty → 0; text → null. */
    public static function amount(mixed $value): ?int
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return 0;
        }
        $digits = preg_replace('/[\s.,]|fcfa|xaf|f$/i', '', $raw);

        return ctype_digit($digits) ? (int) $digits : null;
    }

    /** Monthly, Quarterly or Yearly, also in French and any case. */
    public static function cycle(string $value): ?BillingCycle
    {
        return match (mb_strtolower(trim($value))) {
            '', 'monthly', 'mensuel', 'mensuelle', 'mois' => BillingCycle::Monthly,
            'quarterly', 'trimestriel', 'trimestrielle', 'trimestre' => BillingCycle::Quarterly,
            'yearly', 'annual', 'annuel', 'annuelle', 'an' => BillingCycle::Yearly,
            default => null,
        };
    }

    /** 2026-03-01, 01/03/2026 or 1-3-2026 (day first, as written in Cameroon). */
    public static function date(string $value): ?Carbon
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $value, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? Carbon::create($y, $mo, $d)->startOfDay() : null;
    }

    /** A month (2026-12, 12/2026) or a date in it: the last day of that month. */
    public static function month(string $value): ?Carbon
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{1,2})$/', $value, $m)) {
            [$y, $mo] = [(int) $m[1], (int) $m[2]];
        } elseif (preg_match('#^(\d{1,2})[/.-](\d{4})$#', $value, $m)) {
            [$mo, $y] = [(int) $m[1], (int) $m[2]];
        } else {
            return self::date($value)?->endOfMonth()->startOfDay();
        }

        return $mo >= 1 && $mo <= 12 ? Carbon::create($y, $mo, 1)->endOfMonth()->startOfDay() : null;
    }
}
