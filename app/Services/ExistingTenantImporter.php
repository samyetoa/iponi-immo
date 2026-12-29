<?php

namespace App\Services;

use App\Enums\BillingCycle;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Role;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Sequence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Enters tenants who rented before Iponi Immo: their shop, subscription and what they still owe.
 *
 * Nothing is billed for the past: billing starts the day after "paid up to". A debt becomes ONE invoice of kind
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
                } elseif (isset($newTenants[$phone]) && $newTenants[$phone] !== mb_strtolower($text('businessName'))) {
                    $fail('phone', __('This phone number is already used for another business in this list.'));
                }
                if (! $tenant && $text('businessName') === '') {
                    $fail('businessName', __('Enter the business name.'));
                }
                if (! $tenant && $text('contactName') === '') {
                    $fail('contactName', __('Enter the contact person.'));
                }
                $email = $text('email', 150);
                if (! $tenant && $email !== '' && (! filter_var($email, FILTER_VALIDATE_EMAIL) || User::where('email', $email)->exists())) {
                    $fail('email', __('This email is not valid or is already used.'));
                }
                if (! $tenant && $phone !== '') {
                    $newTenants[$phone] = mb_strtolower($text('businessName'));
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
            $start = self::date($text('startDate', 20));
            if (! $start || $start->gt($today)) {
                $fail('startDate', __('Enter the real start date (not in the future).'));
            }
            $paidUpTo = self::month($text('paidUpTo', 20));
            if (! $paidUpTo) {
                $fail('paidUpTo', __('Enter the month the tenant has paid up to.'));
            } elseif ($start && $paidUpTo->lt($start->copy()->startOfMonth()->subDay())) {
                $fail('paidUpTo', __('"Paid up to" cannot be before the start date.'));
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
                'start' => $start, 'paidUpTo' => $paidUpTo, 'debt' => max(0, $debt), 'due' => $due,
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
        $slug = 'ten-'.(Str::slug($plan['businessName']) ?: 'tenant').'-'.Str::lower(Str::random(5));
        $user = User::create([
            'name' => $plan['contactName'], 'phone' => $plan['phone'],
            'email' => $plan['email'] ?: 'tenant-'.Str::after($slug, 'ten-').'@boutikflow.invalid',
            // Nobody knows this password: "Send sign-in details" texts them a new one.
            'password' => Str::password(16), 'role_id' => Role::where('name', 'Tenant')->value('id'),
            'active' => true, 'email_verified_at' => now(), 'must_change_password' => true,
        ]);
        $initials = collect(preg_split('/\s+/', $plan['businessName']))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');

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
            // The real end is unknown: two years from the app's first bill, as for a new rental.
            'end_date' => $plan['paidUpTo']->copy()->addYears(2), 'billed_until' => $plan['paidUpTo'],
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
        $this->activity->record('lease.imported', "Entered existing tenant {$tenant->business_name} in shop {$shop->code}", $lease, [
            'shop' => $shop->code, 'tenant' => $tenant->business_name, 'monthly_rent' => $plan['rent'],
            'paid_up_to' => $plan['paidUpTo']->toDateString(), 'opening_balance' => $plan['debt'], 'caution' => $plan['caution'],
        ], $by);

        return $lease;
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
