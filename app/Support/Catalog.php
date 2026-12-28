<?php

namespace App\Support;

use App\Enums\LeaseStatus;
use App\Http\Controllers\Manager\UserController;
use App\Models\ActivityLog;
use App\Models\CollectorStint;
use App\Models\Invoice;
use App\Models\Issue;
use App\Models\Lease;
use App\Models\Receipt;
use App\Models\Reminder;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * Zones and shops as the screens expect them, limited to what the user may see:
 * administrators see everything, zone managers the zones they manage, other staff the zones they are attached to.
 */
class Catalog
{
    /** When set, every list is limited to this tenant's own data (the tenant portal). */
    private static ?Tenant $tenant = null;

    /**
     * Run a callback with all lists limited to one tenant: their shops, leases, invoices, receipts and issues.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function forTenant(Tenant $tenant, callable $callback): mixed
    {
        self::$tenant = $tenant;

        try {
            return $callback();
        } finally {
            self::$tenant = null;
        }
    }

    /** Everything the tenant portal screens are built from. */
    public static function tenantPortal(User $user): array
    {
        $tenant = $user->tenant;

        if (! $tenant) {
            return [];
        }

        return self::forTenant($tenant, fn () => [
            'activeTenantId' => self::tenantKey($tenant),
            // Account facts for the profile page.
            'tenantAccount' => [
                'active' => (bool) $user->active && $tenant->leases()->active()->exists(),
                'lastSeen' => $user->last_seen_at?->toIso8601String(),
                'activeLeases' => $tenant->leases()->active()->count(),
            ],
            'dbZones' => self::zones($user),
            'dbShops' => self::shops($user),
            'dbTenants' => self::tenants($user),
            'dbLeases' => self::leases($user),
            'dbInvoices' => self::invoices($user),
            'dbReceipts' => self::receipts($user),
            'dbIssues' => self::issues($user),
            'dbCollectors' => self::issueStaff($user),
        ]);
    }

    /**
     * Staff the tenant meets in their issue threads (zone managers and commenters): names only.
     *
     * @return list<array<string, mixed>>
     */
    private static function issueStaff(User $user): array
    {
        $ids = Zone::query()->whereIn('id', self::visibleZones($user)->select('id'))->pluck('manager_id')
            ->merge(Issue::query()->whereIn('shop_id', self::tenantShopIds())->pluck('assigned_to'))
            ->merge(Issue::query()->whereIn('shop_id', self::tenantShopIds())->pluck('reported_by'))
            ->merge(\App\Models\IssueComment::query()->whereIn('issue_id', Issue::query()->whereIn('shop_id', self::tenantShopIds())->select('id'))->where('internal', false)->pluck('user_id'))
            ->filter()->unique();

        return User::with('role')->whereIn('id', $ids)->whereDoesntHave('role', fn ($q) => $q->where('name', 'Tenant'))->orderBy('id')->get()
            ->map(fn (User $u) => [
                'id' => (string) $u->id, 'name' => $u->name, 'title' => $u->title ?? '', 'email' => '', 'phone' => '',
                'role' => $u->role->name ?? '', 'active' => $u->active, 'last' => '', 'joined' => '',
            ])->all();
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Shop> */
    private static function tenantShopIds(): \Illuminate\Database\Eloquent\Builder
    {
        return Shop::query()->select('shops.id')->whereHas('leases', fn ($q) => $q->where('tenant_id', self::$tenant?->id));
    }

    /**
     * @return Builder<Zone>
     */
    private static function visibleZones(User $user): Builder
    {
        if (self::$tenant) {
            return Zone::query()->whereIn('id', Shop::query()->select('zone_id')->whereHas('leases', fn ($q) => $q->where('tenant_id', self::$tenant->id)));
        }

        return $user->accessibleZones();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function zones(User $user): array
    {
        return self::visibleZones($user)->orderBy('id')->get()->map(fn (Zone $z) => [
            'id' => $z->slug,
            'name' => $z->name,
            'location' => $z->location ?? '',
            'address' => $z->address ?? '',
            'town' => $z->town ?? '',
            'lat' => (float) $z->lat,
            'lng' => (float) $z->lng,
            'managerId' => (string) ($z->manager_id ?? ''),
        ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function shops(User $user): array
    {
        return Shop::with(['zone', 'leases.tenant', 'leases.shop'])
            ->whereIn('zone_id', self::visibleZones($user)->select('id'))
            ->when(self::$tenant, fn (Builder $q) => $q->whereHas('leases', fn ($l) => $l->where('tenant_id', self::$tenant->id)))
            ->orderBy('id')->get()->map(fn (Shop $s) => $s->setRelation('leases', self::$tenant ? $s->leases->where('tenant_id', self::$tenant->id)->values() : $s->leases))
            ->map(fn (Shop $s) => [
                // Same id format as the sample data, so links to leases and tenants keep working.
                'id' => 'shop-'.strtolower(str_replace('-', '', $s->code)),
                'code' => $s->code,
                'complexId' => $s->zone->slug,
                'complexName' => $s->zone->name,
                'block' => $s->block ?? '',
                'floor' => $s->floor ?? '',
                'areaSqm' => $s->area_sqm,
                'monthlyRent' => $s->monthly_rent,
                'minMonths' => $s->min_months,
                'cautionMonths' => $s->caution_months,
                'category' => $s->category ?? 'shop',
                'status' => $s->status instanceof \BackedEnum ? $s->status->value : $s->status,
                'amenities' => $s->amenities ?? [],
                'tenantId' => ($active = $s->leases->firstWhere('status', LeaseStatus::Active)) ? self::tenantKey($active->tenant) : null,
                'leaseId' => $active ? self::leaseKey($active) : null,
                // Lease history from the database, newest first.
                'leases' => $s->leases->sortByDesc('start_date')->values()->map(fn (Lease $l) => [
                    'key' => 'lease-'.$l->id,
                    'name' => $l->tenant->business_name,
                    'contact' => $l->tenant->contact_name,
                    'tenantId' => (string) $l->tenant_id,
                    'from' => $l->start_date->toDateString(),
                    'to' => $l->status === LeaseStatus::Active ? null : ($l->ended_at ?? $l->end_date)->toDateString(),
                    'rent' => $l->monthly_rent,
                    'reason' => $l->status === LeaseStatus::Active ? 'Current occupant' : 'Lease ended',
                    'deposit' => $l->security_deposit,
                    'depositCondition' => $l->deposit_condition,
                    'depositDeducted' => $l->deposit_deducted,
                    'depositRefunded' => $l->deposit_refunded,
                    'current' => $l->status === LeaseStatus::Active,
                ])->all(),
            ])->all();
    }

    /**
     * Active staff who can be a zone's rent collector.
     *
     * @return list<array<string, mixed>>
     */
    public static function collectors(): array
    {
        return User::with('role')->where('active', true)->whereDoesntHave('role', fn ($q) => $q->where('name', 'Tenant'))
            ->orderBy('id')->get()->map(fn (User $u) => UserController::present($u))->all();
    }

    /**
     * Staff the user's screens name. Zone managers only get themselves, plus the names (no contact details)
     * of whoever collected rent in their zones.
     *
     * @return list<array<string, mixed>>
     */
    public static function collectorsFor(User $user): array
    {
        if (! $user->isZoneManager()) {
            return self::collectors();
        }

        $zones = self::visibleZones($user)->pluck('id');
        $ids = CollectorStint::whereIn('zone_id', $zones)->pluck('user_id')
            ->merge(Receipt::whereHas('invoice.lease.shop', fn ($q) => $q->whereIn('zone_id', $zones))->distinct()->pluck('issued_by'))
            ->push($user->id)->filter()->unique();

        return User::with('role')->whereIn('id', $ids)->orderBy('id')->get()->map(fn (User $u) => [
            ...UserController::present($u),
            ...($u->is($user) ? [] : ['email' => '', 'phone' => '', 'last' => '', 'joined' => '']),
        ])->all();
    }

    /**
     * Tenants as the screens expect them. Administrators see all; other staff only tenants
     * with a lease in one of their zones.
     *
     * @return list<array<string, mixed>>
     */
    public static function tenants(User $user): array
    {
        $tenants = Tenant::with('user')
            ->when(self::$tenant, fn (Builder $q) => $q->whereKey(self::$tenant->id))
            ->when(! self::$tenant && ! $user->isAdministrator(), fn (Builder $q) => $q->whereHas('leases.shop', fn ($s) => $s->whereIn('zone_id', self::visibleZones($user)->select('id'))))
            ->orderBy('id')->get();

        $logins = ActivityLog::where('action', 'auth.login')->whereIn('user_id', $tenants->pluck('user_id'))
            ->latest('id')->limit(max(1, $tenants->count()) * 12 * 3)->get(['user_id', 'ip_address', 'user_agent', 'created_at'])->groupBy('user_id');

        return $tenants->map(fn (Tenant $t) => [
            'id' => $t->slug ?? (string) $t->id,
            'businessName' => $t->business_name,
            'contactName' => $t->contact_name,
            'phone' => $t->user->phone ?? '',
            'email' => $t->user->email,
            'category' => $t->category ?? '',
            'language' => $t->language,
            'joinedDate' => $t->joined_date->toDateString(),
            'avatarInitials' => $t->avatar_initials ?? '',
            'accentColor' => $t->accent_color,
            'lastSeen' => $t->user->last_seen_at?->toIso8601String(),
            'logins' => ($logins[$t->user_id] ?? collect())->take(12)->map(fn (ActivityLog $l) => [
                'at' => $l->created_at->toIso8601String(),
                'ip' => $l->ip_address ?? '',
                'device' => self::device($l->user_agent),
                'mobile' => (bool) preg_match('/Mobile|Android|iPhone/i', (string) $l->user_agent),
            ])->values()->all(),
        ])->all();
    }

    /** A short "Browser · System" label from a user agent. */
    private static function device(?string $ua): string
    {
        $ua = (string) $ua;
        $browser = match (true) {
            str_contains($ua, 'Edg') => 'Edge',
            str_contains($ua, 'Chrome') => 'Chrome',
            str_contains($ua, 'Firefox') => 'Firefox',
            str_contains($ua, 'Safari') => 'Safari',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => '',
        };

        return trim($browser.($os ? ' · '.$os : ''));
    }

    /** Same id format as the sample data: "lease-" + shop code without the dash. */
    private static function leaseKey(Lease $lease): string
    {
        return 'lease-'.strtolower(str_replace('-', '', $lease->shop->code));
    }

    private static function tenantKey(Tenant $tenant): string
    {
        return $tenant->slug ?? (string) $tenant->id;
    }

    private static function shopKey(Shop $shop): string
    {
        return 'shop-'.strtolower(str_replace('-', '', $shop->code));
    }

    /**
     * Active leases in the zones the user can see.
     *
     * @return list<array<string, mixed>>
     */
    public static function leases(User $user): array
    {
        return Lease::with(['shop.zone', 'tenant'])->active()
            ->when(self::$tenant, fn (Builder $q) => $q->where('tenant_id', self::$tenant->id))
            ->whereHas('shop', fn ($q) => $q->whereIn('zone_id', self::visibleZones($user)->select('id')))
            ->orderBy('id')->get()->map(fn (Lease $l) => [
                'id' => self::leaseKey($l),
                'shopId' => self::shopKey($l->shop),
                'shopCode' => $l->shop->code,
                'complexId' => $l->shop->zone->slug,
                'complexName' => $l->shop->zone->name,
                'tenantId' => self::tenantKey($l->tenant),
                'monthlyRent' => $l->monthly_rent,
                'billingCycle' => $l->billing_cycle instanceof \BackedEnum ? $l->billing_cycle->value : $l->billing_cycle,
                'startDate' => $l->start_date->toDateString(),
                'endDate' => $l->end_date->toDateString(),
                'securityDeposit' => $l->security_deposit,
                'activity' => $l->activity,
                'status' => $l->isExpiringSoon() ? 'Expiring Soon' : 'Active',
            ])->all();
    }

    /**
     * Invoices of those leases.
     *
     * @return list<array<string, mixed>>
     */
    public static function invoices(User $user): array
    {
        return Invoice::with(['items', 'lease.shop.zone', 'lease.tenant'])
            ->when(self::$tenant, fn (Builder $q) => $q->whereHas('lease', fn ($l) => $l->where('tenant_id', self::$tenant->id)))
            ->whereHas('lease.shop', fn ($q) => $q->whereIn('zone_id', self::visibleZones($user)->select('id')))
            ->orderBy('id')->get()->map(fn (Invoice $i) => [
                'id' => $i->slug ?? 'inv-'.$i->id,
                'invoiceNumber' => $i->invoice_number,
                'leaseId' => self::leaseKey($i->lease),
                'shopId' => self::shopKey($i->lease->shop),
                'shopCode' => $i->lease->shop->code,
                'complexId' => $i->lease->shop->zone->slug,
                'complexName' => $i->lease->shop->zone->name,
                'tenantId' => self::tenantKey($i->lease->tenant),
                'periodLabel' => $i->period_label,
                'dueDate' => $i->due_date->toDateString(),
                'amountDue' => $i->amount_due,
                'amountPaid' => $i->amount_paid,
                'status' => $i->status instanceof \BackedEnum ? $i->status->value : $i->status,
                'daysLate' => $i->daysLate(),
                'items' => $i->items->map(fn ($it) => ['description' => $it->description, 'amount' => $it->amount])->all(),
            ])->all();
    }

    /**
     * Work orders of the shops the user can see.
     *
     * @return list<array<string, mixed>>
     */
    public static function workOrders(User $user): array
    {
        return WorkOrder::with(['shop', 'checklistItems'])
            ->whereHas('shop', fn ($q) => $q->whereIn('zone_id', self::visibleZones($user)->select('id')))
            ->orderByDesc('id')->get()->map(fn (WorkOrder $w) => [
                'id' => 'wo-'.$w->id,
                'shopId' => self::shopKey($w->shop),
                'type' => $w->type->value,
                'title' => $w->title,
                'notes' => $w->notes ?? '',
                'priority' => $w->priority->value,
                'status' => $w->status->value,
                'vendor' => $w->vendor ?? '',
                'scheduledFor' => $w->scheduled_for?->toDateString() ?? '',
                'cost' => $w->cost,
                'createdAt' => $w->created_at->toDateString(),
                'completedAt' => $w->completed_at?->toDateString(),
                'checklist' => $w->checklistItems->map(fn ($c) => ['label' => $c->label, 'done' => $c->done])->all(),
            ])->all();
    }

    /**
     * Receipts of the invoices the user can see, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function receipts(User $user): array
    {
        return Receipt::with(['invoice', 'issuer', 'payment.tenant'])
            ->when(self::$tenant, fn (Builder $q) => $q->whereHas('invoice.lease', fn ($l) => $l->where('tenant_id', self::$tenant->id)))
            ->whereHas('invoice.lease.shop', fn ($q) => $q->whereIn('zone_id', self::visibleZones($user)->select('id')))
            ->orderByDesc('paid_at')->orderByDesc('id')->get()->map(fn (Receipt $r) => [
                'id' => 'rec-'.$r->id,
                'paymentId' => 'pay-'.$r->payment_id,
                'receiptNumber' => $r->receipt_number,
                'invoiceId' => $r->invoice->slug ?? 'inv-'.$r->invoice_id,
                'invoiceNumber' => $r->invoice_number,
                'shopCode' => $r->shop_code,
                'complexName' => $r->zone_name,
                'tenantId' => self::tenantKey($r->payment->tenant),
                'tenantBusinessName' => $r->tenant_business_name,
                'tenantContactName' => $r->tenant_contact_name,
                'periodLabel' => $r->period_label,
                'amountPaid' => $r->amount_paid,
                'previousBalance' => $r->previous_balance,
                'remainingBalance' => $r->remaining_balance,
                'paymentMethod' => $r->payment_method instanceof \BackedEnum ? $r->payment_method->value : $r->payment_method,
                'referenceId' => $r->reference_id,
                'payerPhone' => $r->payer_phone,
                'paidAt' => $r->paid_at->format('Y-m-d H:i'),
                'issuedBy' => $r->issuer->name ?? 'BoutikFlow Auto-Clearing',
                'issuedById' => $r->issued_by ? (string) $r->issued_by : '',
            ])->all();
    }

    /**
     * Reminders sent for the invoices the user can see, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function reminders(User $user): array
    {
        return Reminder::with(['invoice.lease.tenant', 'sender'])
            ->whereHas('invoice.lease.shop', fn ($q) => $q->whereIn('zone_id', self::visibleZones($user)->select('id')))
            ->orderByDesc('sent_at')->orderByDesc('id')->get()->map(fn (Reminder $r) => [
                'id' => 'rem-'.$r->id,
                'invoiceId' => $r->invoice->slug ?? 'inv-'.$r->invoice_id,
                'invoiceNumber' => $r->invoice_number,
                'tenantId' => self::tenantKey($r->invoice->lease->tenant),
                'tenantName' => $r->tenant_name,
                'shopCode' => $r->shop_code,
                'channel' => $r->channel->value,
                'level' => $r->level->value,
                'message' => $r->message,
                'amount' => $r->amount,
                'sentAt' => $r->sent_at->toDateString(),
                'by' => $r->sender?->name ?? 'Automatic',
            ])->all();
    }

    /**
     * Shop issues of the zones the user can see, newest first, with their comments.
     *
     * @return list<array<string, mixed>>
     */
    public static function issues(User $user): array
    {
        $tenant = self::$tenant;
        // Zone managers do not handle shop issues.
        if (! $tenant && $user->isZoneManager()) {
            return [];
        }
        // A tenant only sees issues from their own shops since they moved in, and never the internal notes.
        $since = $tenant ? Lease::query()->where('tenant_id', $tenant->id)->selectRaw('shop_id, min(start_date) as since')->groupBy('shop_id')->pluck('since', 'shop_id') : null;

        return Issue::with(['shop', 'reporter.tenant', 'comments.author.tenant'])
            ->when($tenant, fn (Builder $q) => $q->whereIn('shop_id', self::tenantShopIds()))
            ->whereHas('shop', fn ($q) => $q->whereIn('zone_id', self::visibleZones($user)->select('id')))
            ->orderByDesc('created_at')->orderByDesc('id')->get()
            ->when($since, fn ($c) => $c->filter(fn (Issue $i) => $i->created_at->toDateString() >= substr((string) $since[$i->shop_id], 0, 10)))
            ->map(fn (Issue $i) => [
                'id' => 'iss-'.$i->id,
                'shopId' => self::shopKey($i->shop),
                'title' => $i->title,
                'detail' => $i->detail ?? '',
                'category' => $i->category->value,
                'severity' => $i->severity->value,
                'status' => $i->status->value,
                'reportedBy' => self::actorKey($i->reporter),
                'at' => $i->created_at->toDateString(),
                'resolvedAt' => $i->resolved_at?->toDateString(),
                'photos' => array_map(fn ($p) => Storage::disk('public')->url($p), $i->photos ?? []),
                'assignedTo' => $i->assigned_to ? (string) $i->assigned_to : null,
                'comments' => $i->comments->when($tenant, fn ($c) => $c->where('internal', false))->sortBy('created_at')->values()->map(fn ($c) => [
                    'id' => 'c-'.$c->id,
                    'by' => self::actorKey($c->author),
                    'text' => $c->text,
                    'internal' => $c->internal,
                    'at' => $c->created_at->toIso8601String(),
                ])->all(),
            ])->values()->all();
    }

    /** Staff are known by their user id, tenants as "tenant:<id>" (what the screens expect). */
    private static function actorKey(?User $user): string
    {
        if (! $user) {
            return '';
        }

        return $user->tenant ? 'tenant:'.self::tenantKey($user->tenant) : (string) $user->id;
    }

    /**
     * Who collected rent in each zone over time, newest first (keyed by zone slug).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function collectorLog(User $user): array
    {
        return CollectorStint::with('zone:id,slug')
            ->whereIn('zone_id', self::visibleZones($user)->select('id'))
            ->orderByDesc('from_date')->orderByDesc('id')->get()
            ->groupBy(fn (CollectorStint $c) => $c->zone->slug)
            ->map(fn ($rows) => $rows->map(fn (CollectorStint $c) => [
                'userId' => (string) $c->user_id,
                'from' => $c->from_date->toDateString(),
                'to' => $c->to_date?->toDateString(),
            ])->values()->all())->all();
    }
}
