<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BoutikFlowController;
use App\Http\Middleware\SetLocale;
use App\Models\Tenant;
use App\Services\StringSanitizationService;
use App\Support\Catalog;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\BillingNotifier;
use App\Services\PhoneLoginCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends BoutikFlowController
{
    public function show(Request $request, string $id): Response
    {
        return $this->page('manager/Tenants', 'tenants', props: ['tenantId' => $id, ...$this->catalog($request)]);
    }

    public function index(Request $request): Response
    {
        return $this->page('manager/Tenants', 'tenants', props: $this->catalog($request));
    }

    public function store() {}

    /**
     * Edit a tenant's business and contact details (and the phone/email of the account they sign in with).
     */
    public function update(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity, Tenant $tenant): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('Manage leases'), 403);
        $tenant->load('user', 'leases.shop');
        abort_unless(
            $request->user()->isAdministrator() || $tenant->leases->contains(fn ($l) => $request->user()->canAccessZone($l->shop->zone_id)),
            403,
        );

        $request->merge([
            'businessName' => $sanitizer->sanitize($request->input('businessName')),
            'contactName' => $sanitizer->sanitize($request->input('contactName')),
            'category' => $sanitizer->sanitize($request->input('category')),
        ]);
        $userId = $tenant->user?->id;
        $data = $request->validate([
            'businessName' => ['nullable', 'string', 'max:120'],
            'contactName' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'max:80'],
            'language' => ['required', Rule::in(SetLocale::SUPPORTED)],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 ().-]{8,20}$/'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
        ], [], ['businessName' => 'company', 'contactName' => 'tenant name']);

        $phone = PhoneLoginCode::normalizePhone($data['phone']);
        if (User::where('phone', $phone)->when($userId, fn ($q) => $q->whereKeyNot($userId))->exists()) {
            throw ValidationException::withMessages(['phone' => __('This phone number is already used by another account.')]);
        }

        DB::transaction(function () use ($tenant, $data, $phone) {
            $tenant->update(['business_name' => $data['businessName'] ?? '', 'contact_name' => $data['contactName'], 'category' => $data['category'], 'language' => $data['language']]);
            $tenant->user?->update(array_filter([
                'name' => $data['contactName'], 'phone' => $phone, 'email' => $data['email'] ?? null,
            ], fn ($v) => $v !== null));
        });
        $activity->record('tenant.updated', "Updated tenant {$tenant->displayName()}", $tenant);

        return back();
    }

    /** Send the tenant what they were billed, paid and still owe, by email or SMS. */
    public function statement(Request $request, BillingNotifier $notifier, ActivityLogService $activity, Tenant $tenant): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('Record payments'), 403);
        $tenant->load('user', 'leases.shop');
        abort_unless(
            $request->user()->isAdministrator() || $tenant->leases->contains(fn ($l) => $request->user()->canAccessZone($l->shop->zone_id)),
            403,
        );

        $channel = $notifier->sendStatement($tenant);
        if ($channel) {
            $activity->record('tenant.statement', "Sent a statement to {$tenant->displayName()}", $tenant);
        }
        Inertia::flash('statement', ['name' => $tenant->displayName(), 'channel' => $channel]);

        return back();
    }

    /**
     * Needs the "Manage shops" permission and access to the target zone.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, StringSanitizationService $sanitizer, ?Tenant $tenant = null): array
    {
        abort_unless($request->user()->hasPermission('Manage shops'), 403);

        // Strip tags and whitespace first; codes are stored upper-case, so compare them that way.
        $request->merge([
            'code' => strtoupper($sanitizer->sanitize($request->input('code'))),
            'block' => $sanitizer->sanitize($request->input('block')) ?: null,
            'floor' => $sanitizer->sanitize($request->input('floor')) ?: null,
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/', Rule::unique('shops', 'code')->ignore($shop?->id)],
            'complexId' => ['required', 'string', Rule::exists('zones', 'slug')],
            'block' => ['sometimes', 'nullable', 'string', 'max:50'],
            'floor' => ['sometimes', 'nullable', 'string', 'max:50'],
            'areaSqm' => ['required', 'integer', 'min:1', 'max:100000'],
            'monthlyRent' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'minMonths' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:60'],
        ], [
            'code.regex' => __('The shop code may only contain letters, digits and dashes.'),
            'code.unique' => __('A shop with this code already exists.'),
        ], ['complexId' => 'zone', 'areaSqm' => 'area', 'monthlyRent' => 'monthly rent', 'minMonths' => 'minimum months']);

        $zone = Zone::where('slug', $validated['complexId'])->firstOrFail();

        if (! $request->user()->canAccessZone($zone->id)) {
            throw ValidationException::withMessages(['complexId' => __('You cannot manage shops in this zone.')]);
        }
        if ($shop && $shop->zone_id !== $zone->id && $shop->currentLease()->exists()) {
            throw ValidationException::withMessages(['complexId' => __('A shop with an active lease cannot be moved to another zone.')]);
        }

        return [
            'zone_id' => $zone->id,
            'code' => $validated['code'],
            'block' => $validated['block'] ?? null,
            'floor' => $validated['floor'] ?? null,
            'area_sqm' => $validated['areaSqm'],
            'monthly_rent' => $validated['monthlyRent'],
            'min_months' => $validated['minMonths'] ?? $shop?->min_months,
        ];
    }

    /**
     * Tenants plus the zones, shops, leases and invoices the tenant screens are built from.
     *
     * @return array<string, mixed>
     */
    private function catalog(Request $request): array
    {
        $user = $request->user();

        return [
            'dbTenants' => Catalog::tenants($user),
            'dbZones' => Catalog::zones($user),
            'dbShops' => Catalog::shops($user),
            'dbLeases' => Catalog::leases($user),
            'dbInvoices' => Catalog::invoices($user),
            'dbReceipts' => Catalog::receipts($user),
        ];
    }
}
