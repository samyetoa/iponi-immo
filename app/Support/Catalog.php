<?php

namespace App\Support;

use App\Enums\LeaseStatus;
use App\Http\Controllers\Manager\UserController;
use App\Models\ActivityLog;
use App\Models\CollectorStint;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Issue;
use App\Models\IssueComment;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Reminder;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Zones and shops as the screens expect them, limited to what the user may see:
 * administrators see everything, zone managers the zones they manage, other staff the zones they are attached to.
 */
class Catalog
{
    /** When set, every list is limited to this tenant's own data (the tenant portal). */
    private static ?Tenant $tenant = null;

    /**
     * While remembering: rows already read, by model class and id, so building several lists
     * in one request reads each zone, shop, lease, tenant and invoice only once.
     *
     * @var array<class-string, array<int|string, Model>>|null
     */
    private static ?array $loaded = null;

    /**
     * While remembering: the collector list, which several props of one page ask for.
     *
     * @var list<array<string, mixed>>|null
     */
    private static ?array $collectors = null;

    /**
     * Run a callback with rows shared between lists. Only for requests that change nothing:
     * after a write, a remembered row could be out of date.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function remembering(callable $callback): mixed
    {
        [$loaded, $collectors, $sources] = [self::$loaded, self::$collectors, self::$sources];
        self::$loaded ??= [];
        self::$sources = null;

        try {
            return $callback();
        } finally {
            [self::$loaded, self::$collectors, self::$sources] = [$loaded, $collectors, $sources];
        }
    }

    /**
     * The tables each cached list is built from. A list is built again only when one of its own tables
     * changed. "users_seen" and "shops_status" are frequent small updates noted apart (see LIGHT_UPDATES).
     */
    private const DEPENDS = [
        'zones' => ['zones'],
        'shops' => ['shops', 'shops_status', 'zones', 'leases', 'tenants'],
        'collectors' => ['users', 'users_seen', 'roles'],
        'collectorsFor' => ['users', 'users_seen', 'roles', 'collector_stints', 'receipts', 'invoices', 'leases', 'shops', 'zones'],
        'tenants' => ['tenants', 'users', 'users_seen', 'activity_logs', 'leases', 'shops', 'zones'],
        'leases' => ['leases', 'shops', 'zones', 'tenants'],
        'invoices' => ['invoices', 'invoice_items', 'leases', 'shops', 'zones', 'tenants'],
        'workOrders' => ['work_orders', 'work_order_checklist_items', 'shops', 'zones'],
        'receipts' => ['receipts', 'payments', 'invoices', 'users', 'tenants', 'leases', 'shops', 'zones'],
        'reminders' => ['reminders', 'users', 'invoices', 'leases', 'tenants', 'shops', 'zones'],
        'issues' => ['issues', 'issue_comments', 'users', 'tenants', 'shops', 'zones', 'leases'],
        'collectorLog' => ['collector_stints', 'zones'],
        'tenantAccount' => ['leases', 'users', 'users_seen'],
        'issueStaff' => ['users', 'roles', 'zones', 'issues', 'issue_comments', 'leases', 'shops'],
        'commission-leases' => ['leases', 'shops', 'zones', 'tenants', 'invoices', 'invoice_items', 'settings'],
    ];

    /**
     * Updates of only these columns are noted under another name, so that only the lists showing them are rebuilt:
     * a sign-in stamps users.last_seen_at, and a payment moves a shop's status (only the shop list shows it).
     */
    private const LIGHT_UPDATES = [
        'users' => [['last_seen_at', 'updated_at', 'remember_token'], 'users_seen'],
        'shops' => [['status', 'updated_at'], 'shops_status'],
    ];

    /** What decides which zones a user other than an administrator sees: their lists depend on it too. */
    private const ACCESS = ['zones', 'zone_user', 'roles', 'users'];

    /**
     * Last change of each table, shared by every process (the next page load reads it). One cache
     * entry for all tables: on this server every cache file read or written costs several milliseconds.
     */
    private const CHANGED_KEY = 'catalog:changed';

    /** @var array<string, true> Tables written in this process since other processes were last told. */
    private static array $dirty = [];

    /** @var array<string, int> Writes per table in this process: a list read after a write here is never an old copy. */
    private static array $local = [];

    /** @var array{state: array<string, mixed>, changed: array<string, mixed>}|null Read once per request. */
    private static ?array $sources = null;

    /**
     * Note every insert, update and delete the app runs, by table: model saves, bulk updates,
     * pivot changes and raw queries alike. Registered once, in AppServiceProvider.
     */
    public static function noteQuery(string $sql): void
    {
        $sql = ltrim($sql);
        $first = strtolower($sql[0] ?? '');
        if ($first !== 'i' && $first !== 'u' && $first !== 'd') {
            return;
        }
        if (! preg_match('/^(?:insert\s+(?:or\s+\w+\s+)?into|update|delete\s+from)\s+[`"\[]?(\w+)/i', $sql, $m)) {
            return;
        }

        $table = strtolower($m[1]);
        // Frequent updates of a column or two that few lists show are noted apart (see LIGHT_UPDATES).
        if (isset(self::LIGHT_UPDATES[$table]) && preg_match('/^update\s+\S+\s+set\s+(.+?)\s+where\s/is', $sql, $set)) {
            [$columnsOnly, $as] = self::LIGHT_UPDATES[$table];
            preg_match_all('/[`"]?(\w+)[`"]?\s*=\s*\?/', $set[1], $columns);
            if ($columns[1] !== [] && array_diff($columns[1], $columnsOnly) === []) {
                $table = $as;
            }
        }

        self::$dirty[$table] = true;
        self::$local[$table] = (self::$local[$table] ?? 0) + 1;
    }

    /** Whether tables were written since other processes were last told. */
    public static function hasUnpublishedWrites(): bool
    {
        return self::$dirty !== [];
    }

    /** Tell other processes (the next page load) which tables changed: lists built from them are out of date. */
    public static function changed(): void
    {
        $changed = Cache::get(self::CHANGED_KEY);
        $changed = is_array($changed) ? $changed : [];
        foreach (array_keys(self::$dirty) as $table) {
            $changed[$table] = Str::random(16);
        }
        Cache::forever(self::CHANGED_KEY, $changed);
        self::$dirty = [];
    }

    /**
     * The state of every source table (rows, latest updated_at), in one query, and the last change of
     * each as other processes reported it. The state also catches changes made outside the app.
     *
     * @return array{state: array<string, mixed>, changed: array<string, mixed>}
     */
    private static function sources(): array
    {
        if (self::$sources !== null) {
            return self::$sources;
        }

        $tables = array_values(array_diff(array_unique(array_merge(self::ACCESS, ...array_values(self::DEPENDS))), array_column(self::LIGHT_UPDATES, 1)));
        $columns = [];
        foreach ($tables as $table) {
            $columns[] = match ($table) {
                // Sign-ins and status changes move updated_at here: rows are counted, edits known from the writes noted above.
                'users', 'shops' => "(select count(*) from {$table}) as {$table}",
                'activity_logs' => '(select max(id) from activity_logs) as activity_logs',
                'zone_user' => "(select count(*) || ':' || coalesce(sum(zone_id * 7919 + user_id), 0) from zone_user) as zone_user",
                default => "(select count(*) || ':' || coalesce(cast(max(updated_at) as varchar(32)), '') from {$table}) as {$table}",
            };
        }
        $state = (array) DB::selectOne('select '.implode(', ', $columns));

        $changed = Cache::get(self::CHANGED_KEY);

        return self::$sources = ['state' => $state, 'changed' => is_array($changed) ? $changed : []];
    }

    /**
     * What a cached list is valid for: the day (late days and "expiring soon" depend on it), the language,
     * this code, and the state and last change of each table the list is built from.
     *
     * @param  list<string>  $tables
     */
    private static function stamp(array $tables): string
    {
        $sources = self::sources();
        $parts = [now()->toDateString(), app()->getLocale(), filemtime(__FILE__), filemtime(app_path('Http/Controllers/Manager/UserController.php'))];
        foreach ($tables as $table) {
            $parts[$table] = [$sources['state'][$table] ?? null, $sources['changed'][$table] ?? null, self::$local[$table] ?? 0];
        }

        return md5(json_encode($parts, JSON_THROW_ON_ERROR));
    }

    /**
     * A list from the cache when none of its tables changed since it was built, otherwise built and stored.
     * Only on requests that change nothing (see remembering()); everywhere else the list is always built.
     * Administrators all see the same lists, so they share one copy.
     *
     * @template T of array
     *
     * @param  callable(): T  $build
     * @return T
     */
    private static function cached(string $list, ?User $user, callable $build): array
    {
        if (self::$loaded === null) {
            return $build();
        }

        [$scope, $tables] = match (true) {
            $user === null => ['all', self::DEPENDS[$list]],
            self::$tenant !== null => ['tenant'.self::$tenant->id.'-user'.$user->id, [...self::DEPENDS[$list], ...self::ACCESS]],
            $user->isAdministrator() => ['admin', self::DEPENDS[$list]],
            default => ['user'.$user->id, [...self::DEPENDS[$list], ...self::ACCESS]],
        };
        $key = "catalog:v4:{$list}:{$scope}";
        $stamp = self::stamp(array_values(array_unique($tables)));

        $hit = Cache::get($key);
        if (is_array($hit) && ($hit['stamp'] ?? null) === $stamp) {
            return $hit['data'];
        }

        $data = $build();
        // Built from data that changed while building (a write in this process)? Then do not keep it.
        if (self::stamp(array_values(array_unique($tables))) === $stamp) {
            Cache::put($key, ['stamp' => $stamp, 'data' => $data], now()->addDay());
        }

        return $data;
    }

    /**
     * A list that is the same for every user (an administrator-only figure, say), cached like the lists above.
     * Its name must be a key of DEPENDS.
     *
     * @template T of array
     *
     * @param  callable(): T  $build
     * @return T
     */
    public static function shared(string $name, callable $build): array
    {
        return self::cached($name, null, $build);
    }

    /** @param  iterable<Model>  $models */
    private static function remember(iterable $models): void
    {
        if (self::$loaded === null) {
            return;
        }
        foreach ($models as $model) {
            self::$loaded[$model::class][$model->getKey()] = $model;
        }
    }

    /**
     * Set a belongs-to relation on each model, like eager loading, but reusing rows already read
     * while remembering. The rest are read in one query.
     *
     * @param  iterable<Model|null>  $models
     */
    private static function attach(iterable $models, string $relation): void
    {
        $models = collect($models)->filter()->reject(fn (Model $m) => $m->relationLoaded($relation))->values();
        if ($models->isEmpty()) {
            return;
        }

        /** @var BelongsTo<Model, Model> $belongsTo */
        $belongsTo = $models->first()->{$relation}();
        $related = $belongsTo->getRelated();
        $foreignKey = $belongsTo->getForeignKeyName();
        $known = self::$loaded[$related::class] ?? [];

        $missing = $models->pluck($foreignKey)->filter()->unique()->reject(fn ($id) => isset($known[$id]))->values();
        if ($missing->isNotEmpty()) {
            $found = $related->newQuery()->whereKey($missing->all())->get();
            self::remember($found);
            foreach ($found as $model) {
                $known[$model->getKey()] = $model;
            }
        }

        foreach ($models as $model) {
            $model->setRelation($relation, $known[$model->{$foreignKey}] ?? null);
        }
    }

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
            'tenantAccount' => self::cached('tenantAccount', $user, function () use ($user, $tenant) {
                $activeLeases = $tenant->leases()->active()->count();

                return [
                    'active' => (bool) $user->active && $activeLeases > 0,
                    'lastSeen' => $user->last_seen_at?->toIso8601String(),
                    'activeLeases' => $activeLeases,
                ];
            }),
            'dbZones' => self::zones($user),
            'dbShops' => self::shops($user),
            'dbTenants' => self::tenants($user),
            'dbLeases' => self::leases($user),
            'dbInvoices' => self::invoices($user),
            'dbReceipts' => self::receipts($user),
            'dbIssues' => self::issues($user),
            'dbCollectors' => self::cached('issueStaff', $user, fn () => self::issueStaff($user)),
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
            ->merge(IssueComment::query()->whereIn('issue_id', Issue::query()->whereIn('shop_id', self::tenantShopIds())->select('id'))->where('internal', false)->pluck('user_id'))
            ->filter()->unique();

        return User::listed()->with('role')->whereIn('id', $ids)->whereDoesntHave('role', fn ($q) => $q->where('name', 'Tenant'))->orderByDesc('id')->get()
            ->map(fn (User $u) => [
                'id' => (string) $u->id, 'name' => $u->name, 'title' => $u->title ?? '', 'email' => '', 'phone' => '',
                'role' => $u->role->name ?? '', 'active' => $u->active, 'last' => '', 'joined' => '',
            ])->all();
    }

    /** @return Builder<Shop> */
    private static function tenantShopIds(): Builder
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
        return self::cached('zones', $user, fn () => self::buildZones($user));
    }

    /** @return list<array<string, mixed>> */
    private static function buildZones(User $user): array
    {
        $zones = self::visibleZones($user)->orderByDesc('id')->get();
        self::remember($zones);

        return $zones->map(fn (Zone $z) => [
            'id' => $z->slug,
            'name' => $z->name,
            'location' => $z->location ?? '',
            'address' => $z->address ?? '',
            'town' => $z->town ?? '',
            // Optional: a zone can be created without its location.
            'lat' => $z->lat !== null ? (float) $z->lat : null,
            'lng' => $z->lng !== null ? (float) $z->lng : null,
            'managerId' => (string) ($z->manager_id ?? ''),
        ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function shops(User $user): array
    {
        return self::cached('shops', $user, fn () => self::buildShops($user));
    }

    /** @return list<array<string, mixed>> */
    private static function buildShops(User $user): array
    {
        $shops = Shop::with('leases')
            ->whereIn('zone_id', self::visibleZones($user)->select('id'))
            ->when(self::$tenant, fn (Builder $q) => $q->whereHas('leases', fn ($l) => $l->where('tenant_id', self::$tenant->id)))
            // By code, as read by people (A-2 before A-10): codes start with their zone's letter.
            ->get()->sortBy('code', SORT_NATURAL | SORT_FLAG_CASE)->values();
        self::attach($shops, 'zone');
        $shops->each(fn (Shop $s) => $s->leases->each(fn (Lease $l) => $l->setRelation('shop', $s)));
        self::attach($shops->flatMap->leases, 'tenant');
        self::remember($shops);
        self::remember($shops->flatMap->leases);

        return $shops->map(fn (Shop $s) => $s->setRelation('leases', self::$tenant ? $s->leases->where('tenant_id', self::$tenant->id)->values() : $s->leases))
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
                    'name' => $l->tenant->displayName(),
                    'contact' => $l->tenant->contact_name,
                    'tenantId' => (string) $l->tenant_id,
                    'from' => $l->start_date->toDateString(),
                    'startUnknown' => $l->startUnknown(),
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
        if (self::$loaded !== null) {
            return self::$collectors ??= self::cached('collectors', null, fn () => self::readCollectors());
        }

        return self::readCollectors();
    }

    /** @return list<array<string, mixed>> */
    private static function readCollectors(): array
    {
        return User::listed()->with('role')->where('active', true)->whereDoesntHave('role', fn ($q) => $q->where('name', 'Tenant'))
            ->orderByDesc('id')->get()->map(fn (User $u) => UserController::present($u))->all();
    }

    /**
     * Staff the user's screens name. Zone managers only get themselves, plus the names (no contact details)
     * of whoever collected rent in their zones.
     *
     * @return list<array<string, mixed>>
     */
    public static function collectorsFor(User $user): array
    {
        return self::cached('collectorsFor', $user, fn () => self::buildCollectorsFor($user));
    }

    /** @return list<array<string, mixed>> */
    private static function buildCollectorsFor(User $user): array
    {
        if (! $user->isZoneManager()) {
            return self::collectors();
        }

        $zones = self::visibleZones($user)->pluck('id');
        $ids = CollectorStint::whereIn('zone_id', $zones)->pluck('user_id')
            ->merge(Receipt::whereHas('invoice.lease.shop', fn ($q) => $q->whereIn('zone_id', $zones))->distinct()->pluck('issued_by'))
            ->push($user->id)->filter()->unique();

        return User::listed()->with('role')->whereIn('id', $ids)->orderByDesc('id')->get()->map(fn (User $u) => [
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
        return self::cached('tenants', $user, fn () => self::buildTenants($user));
    }

    /** @return list<array<string, mixed>> */
    private static function buildTenants(User $user): array
    {
        $tenants = Tenant::with('user', 'leases')
            ->when(self::$tenant, fn (Builder $q) => $q->whereKey(self::$tenant->id))
            ->when(! self::$tenant && ! $user->isAdministrator(), fn (Builder $q) => $q->whereHas('leases.shop', fn ($s) => $s->whereIn('zone_id', self::visibleZones($user)->select('id'))))
            ->orderByDesc('id')->get();
        self::remember($tenants);

        $logins = ActivityLog::where('action', 'auth.login')->whereIn('user_id', $tenants->pluck('user_id'))
            ->latest('id')->limit(max(1, $tenants->count()) * 12 * 3)->get(['user_id', 'ip_address', 'user_agent', 'created_at'])->groupBy('user_id');

        return $tenants->map(fn (Tenant $t) => [
            'id' => $t->slug ?? (string) $t->id,
            'businessName' => $t->business_name,
            // The name shown everywhere; businessName (the company) is optional.
            'contactName' => $t->displayName(),
            'phone' => $t->user->phone ?? '',
            'email' => $t->user->email,
            'category' => $t->category ?? '',
            'language' => $t->language,
            'joinedDate' => $t->joined_date->toDateString(),
            'joinedUnknown' => $t->joinedUnknown(),
            'avatarInitials' => self::initials($t->displayName()),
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

    /** "Marie Ngo" gives "MN". */
    private static function initials(string $name): string
    {
        return collect(preg_split('/\s+/', trim($name)) ?: [])->take(2)->map(fn (string $w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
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
     * A lease's shop (with its zone) and tenant, as the lease and invoice lists show them.
     *
     * @param  iterable<Lease|null>  $leases
     */
    private static function attachLeaseDetails(iterable $leases): void
    {
        $leases = collect($leases)->filter();
        self::attach($leases, 'shop');
        self::attach($leases->pluck('shop'), 'zone');
        self::attach($leases, 'tenant');
        self::remember($leases);
    }

    /**
     * Active leases in the zones the user can see.
     *
     * @return list<array<string, mixed>>
     */
    public static function leases(User $user): array
    {
        return self::cached('leases', $user, fn () => self::buildLeases($user));
    }

    /** @return list<array<string, mixed>> */
    private static function buildLeases(User $user): array
    {
        $leases = Lease::query()->active()
            ->when(self::$tenant, fn (Builder $q) => $q->where('tenant_id', self::$tenant->id))
            ->whereHas('shop', fn ($q) => $q->whereIn('zone_id', self::visibleZones($user)->select('id')))
            ->orderByDesc('id')->get();
        self::attachLeaseDetails($leases);

        return $leases->map(fn (Lease $l) => [
            'id' => self::leaseKey($l),
            'shopId' => self::shopKey($l->shop),
            'shopCode' => $l->shop->code,
            'complexId' => $l->shop->zone->slug,
            'complexName' => $l->shop->zone->name,
            'tenantId' => self::tenantKey($l->tenant),
            'monthlyRent' => $l->monthly_rent,
            'billingCycle' => $l->billing_cycle instanceof \BackedEnum ? $l->billing_cycle->value : $l->billing_cycle,
            'startDate' => $l->start_date->toDateString(),
            'startUnknown' => $l->startUnknown(),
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
        return self::cached('invoices', $user, fn () => self::buildInvoices($user));
    }

    /**
     * Read as plain rows, not models: there are hundreds of invoices and this list is rebuilt after every payment.
     * Only the few leases, shops, zones and tenants they name are loaded as models.
     *
     * @return list<array<string, mixed>>
     */
    private static function buildInvoices(User $user): array
    {
        $invoices = Invoice::query()
            ->when(self::$tenant, fn (Builder $q) => $q->whereHas('lease', fn ($l) => $l->where('tenant_id', self::$tenant->id)))
            ->whereHas('lease.shop', fn ($q) => $q->whereIn('zone_id', self::visibleZones($user)->select('id')))
            ->orderByDesc('id')->toBase()->get();
        $items = $invoices->isEmpty() ? collect() : InvoiceItem::query()->whereIn('invoice_id', $invoices->pluck('id'))->toBase()->get()->groupBy('invoice_id');
        $leases = self::modelsById(Lease::class, $invoices->pluck('lease_id'));
        self::attachLeaseDetails($leases);
        $today = now()->toDateString();

        return $invoices->map(function (\stdClass $i) use ($items, $leases, $today) {
            $lease = $leases[$i->lease_id];
            $due = substr((string) $i->due_date, 0, 10);

            return [
                'id' => $i->slug ?? 'inv-'.$i->id,
                'invoiceNumber' => $i->invoice_number,
                'leaseId' => self::leaseKey($lease),
                'shopId' => self::shopKey($lease->shop),
                'shopCode' => $lease->shop->code,
                'complexId' => $lease->shop->zone->slug,
                'complexName' => $lease->shop->zone->name,
                'tenantId' => self::tenantKey($lease->tenant),
                'periodLabel' => $i->period_label,
                'dueDate' => $due,
                'amountDue' => $i->amount_due,
                'amountPaid' => $i->amount_paid,
                'status' => $i->status,
                // As Invoice::daysLate(): whole days since the due date while a balance remains.
                'daysLate' => max(0, $i->amount_due - $i->amount_paid) === 0 || $due > $today ? 0 : self::daysBetween($due, $today),
                'items' => ($items[$i->id] ?? collect())->map(fn (\stdClass $it) => ['description' => $it->description, 'amount' => $it->amount])->values()->all(),
            ];
        })->all();
    }

    /** Whole days from one Y-m-d date to a later one. */
    private static function daysBetween(string $from, string $to): int
    {
        return intdiv((int) strtotime($to.' 00:00:00 UTC') - (int) strtotime($from.' 00:00:00 UTC'), 86400);
    }

    /**
     * Models by id, reusing those already read while remembering; the rest in one query.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $class
     * @param  iterable<int|string|null>  $ids
     * @return array<int|string, TModel>
     */
    private static function modelsById(string $class, iterable $ids): array
    {
        $known = self::$loaded[$class] ?? [];
        $missing = collect($ids)->filter()->unique()->reject(fn ($id) => isset($known[$id]))->values();
        if ($missing->isNotEmpty()) {
            $found = $class::query()->whereKey($missing->all())->get();
            self::remember($found);
            foreach ($found as $model) {
                $known[$model->getKey()] = $model;
            }
        }

        return $known;
    }

    /**
     * Work orders of the shops the user can see.
     *
     * @return list<array<string, mixed>>
     */
    public static function workOrders(User $user): array
    {
        return self::cached('workOrders', $user, fn () => self::buildWorkOrders($user));
    }

    /** @return list<array<string, mixed>> */
    private static function buildWorkOrders(User $user): array
    {
        $workOrders = WorkOrder::with('checklistItems')
            ->whereHas('shop', fn ($q) => $q->whereIn('zone_id', self::visibleZones($user)->select('id')))
            ->orderByDesc('id')->get();
        self::attach($workOrders, 'shop');

        return $workOrders->map(fn (WorkOrder $w) => [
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
        return self::cached('receipts', $user, fn () => self::buildReceipts($user));
    }

    /**
     * Read as plain rows, like the invoices: each receipt carries its own copy of the shop, zone and tenant names.
     *
     * @return list<array<string, mixed>>
     */
    private static function buildReceipts(User $user): array
    {
        $receipts = Receipt::query()
            ->when(self::$tenant, fn (Builder $q) => $q->whereHas('invoice.lease', fn ($l) => $l->where('tenant_id', self::$tenant->id)))
            ->whereHas('invoice.lease.shop', fn ($q) => $q->whereIn('zone_id', self::visibleZones($user)->select('id')))
            ->orderByDesc('paid_at')->orderByDesc('id')->toBase()->get();
        $slugs = $receipts->isEmpty() ? collect() : Invoice::query()->whereKey($receipts->pluck('invoice_id')->unique()->values()->all())->toBase()->pluck('slug', 'id');
        $payers = $receipts->isEmpty() ? collect() : Payment::query()->whereKey($receipts->pluck('payment_id')->unique()->values()->all())->toBase()->pluck('tenant_id', 'id');
        $tenants = self::modelsById(Tenant::class, $payers->values());
        $issuers = $receipts->pluck('issued_by')->filter()->isEmpty() ? collect()
            : User::query()->whereKey($receipts->pluck('issued_by')->filter()->unique()->values()->all())->toBase()->pluck('name', 'id');

        return $receipts->map(fn (\stdClass $r) => [
            'id' => 'rec-'.$r->id,
            'paymentId' => 'pay-'.$r->payment_id,
            'receiptNumber' => $r->receipt_number,
            'invoiceId' => $slugs[$r->invoice_id] ?? 'inv-'.$r->invoice_id,
            'invoiceNumber' => $r->invoice_number,
            'shopCode' => $r->shop_code,
            'complexName' => $r->zone_name,
            'tenantId' => self::tenantKey($tenants[$payers[$r->payment_id]]),
            'tenantBusinessName' => $r->tenant_business_name,
            'tenantContactName' => $r->tenant_contact_name ?: $r->tenant_business_name,
            'periodLabel' => $r->period_label,
            'amountPaid' => $r->amount_paid,
            'previousBalance' => $r->previous_balance,
            'remainingBalance' => $r->remaining_balance,
            'paymentMethod' => $r->payment_method,
            'referenceId' => $r->reference_id,
            'payerPhone' => $r->payer_phone,
            'paidAt' => substr((string) $r->paid_at, 0, 16),
            'issuedBy' => $issuers[$r->issued_by] ?? 'BoutikFlow Auto-Clearing',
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
        return self::cached('reminders', $user, fn () => self::buildReminders($user));
    }

    /** @return list<array<string, mixed>> */
    private static function buildReminders(User $user): array
    {
        $reminders = Reminder::with('sender')
            ->whereHas('invoice.lease.shop', fn ($q) => $q->whereIn('zone_id', self::visibleZones($user)->select('id')))
            ->orderByDesc('sent_at')->orderByDesc('id')->get();
        self::attach($reminders, 'invoice');
        self::attach($reminders->pluck('invoice'), 'lease');
        self::attach($reminders->pluck('invoice')->pluck('lease'), 'tenant');

        return $reminders->map(fn (Reminder $r) => [
            'id' => 'rem-'.$r->id,
            'invoiceId' => $r->invoice->slug ?? 'inv-'.$r->invoice_id,
            'invoiceNumber' => $r->invoice_number,
            'tenantId' => self::tenantKey($r->invoice->lease->tenant),
            'tenantName' => $r->invoice->lease->tenant->displayName(),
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
        return self::cached('issues', $user, fn () => self::buildIssues($user));
    }

    /** @return list<array<string, mixed>> */
    private static function buildIssues(User $user): array
    {
        $tenant = self::$tenant;
        // Zone managers do not handle shop issues.
        if (! $tenant && $user->isZoneManager()) {
            return [];
        }
        // A tenant only sees issues from their own shops since they moved in, and never the internal notes.
        $since = $tenant ? Lease::query()->where('tenant_id', $tenant->id)->selectRaw('shop_id, min(start_date) as since')->groupBy('shop_id')->pluck('since', 'shop_id') : null;

        $issues = Issue::with(['reporter.tenant', 'comments.author.tenant'])
            ->when($tenant, fn (Builder $q) => $q->whereIn('shop_id', self::tenantShopIds()))
            ->whereHas('shop', fn ($q) => $q->whereIn('zone_id', self::visibleZones($user)->select('id')))
            ->orderByDesc('created_at')->orderByDesc('id')->get();
        self::attach($issues, 'shop');

        return $issues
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
        return self::cached('collectorLog', $user, fn () => self::buildCollectorLog($user));
    }

    /** @return array<string, list<array<string, mixed>>> */
    private static function buildCollectorLog(User $user): array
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
