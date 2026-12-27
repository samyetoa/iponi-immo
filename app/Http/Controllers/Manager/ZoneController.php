<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BoutikFlowController;
use App\Models\CollectorStint;
use App\Models\Zone;
use App\Services\ActivityLogService;
use App\Services\StringSanitizationService;
use App\Support\Catalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Response;

class ZoneController extends BoutikFlowController
{
    public function index(Request $request): Response
    {
        return $this->page('manager/Zones', 'zones', props: [
            'dbZones' => Catalog::zones($request->user()),
            'dbShops' => Catalog::shops($request->user()),
            'dbCollectors' => Catalog::collectors(),
            'dbTenants' => Catalog::tenants($request->user()),
            'dbLeases' => Catalog::leases($request->user()),
            'dbInvoices' => Catalog::invoices($request->user()),
            'dbReceipts' => Catalog::receipts($request->user()),
        ]);
    }

    public function store(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity): RedirectResponse
    {
        $data = $this->validated($request, $sanitizer);

        $base = Str::slug($data['name']) ?: 'zone';
        $slug = $base;
        for ($i = 2; Zone::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        $zone = Zone::create(['slug' => $slug, ...$data]);
        $this->assignCollector($zone, $data['manager_id'], null);
        $activity->record('zone.created', "Added zone {$zone->name}", $zone, ['name' => $zone->name, 'manager_id' => $zone->manager_id]);

        return back();
    }

    public function update(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity, Zone $zone): RedirectResponse
    {
        $data = $this->validated($request, $sanitizer, $zone);
        $previous = $zone->manager_id;
        $zone->update($data);
        $activity->record('zone.updated', "Updated zone {$zone->name}", $zone, ['changes' => $activity->changes($zone)]);
        $this->assignCollector($zone, $data['manager_id'], $previous);

        return back();
    }

    public function destroy(Request $request, Zone $zone): RedirectResponse
    {
        abort_unless($request->user()->isAdministrator(), 403);

        if ($zone->shops()->exists()) {
            return back()->withErrors(['zone' => __('This zone still has shops. Move or delete them first.')]);
        }

        $zone->delete();

        return back();
    }

    /**
     * Only administrators create or edit zones.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, StringSanitizationService $sanitizer, ?Zone $zone = null): array
    {
        abort_unless($request->user()->isAdministrator(), 403);

        // Strip tags and whitespace first; empty text becomes null.
        $request->merge(array_map(
            fn ($v) => $sanitizer->sanitize(is_string($v) ? $v : null) ?: null,
            $request->only(['name', 'location', 'address', 'town']),
        ));

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('zones', 'name')->ignore($zone?->id)],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'town' => ['sometimes', 'nullable', 'string', 'max:255'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            // The rent collector must be an active staff account, never a tenant.
            'managerId' => [
                'sometimes', 'nullable', 'integer', 'min:1',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('active', true)
                    ->whereNotIn('role_id', fn ($r) => $r->select('id')->from('roles')->where('name', 'Tenant'))),
            ],
        ], [
            'name.unique' => __('A zone with this name already exists.'),
            'managerId.exists' => __('The rent collector must be an active staff member.'),
        ], ['managerId' => 'rent collector', 'lat' => 'latitude', 'lng' => 'longitude']);

        return [
            'name' => $validated['name'],
            'location' => $validated['location'] ?? null,
            'address' => $validated['address'] ?? null,
            'town' => $validated['town'] ?? null,
            'lat' => $validated['lat'] ?? null,
            'lng' => $validated['lng'] ?? null,
            'manager_id' => isset($validated['managerId']) ? (int) $validated['managerId'] : null,
        ];
    }

    /** Give the collector access to the zone and keep the collector history. */
    private function assignCollector(Zone $zone, ?int $managerId, ?int $previousId): void
    {
        if (! $managerId || $managerId === $previousId) {
            return;
        }

        $zone->users()->syncWithoutDetaching([$managerId]);
        CollectorStint::where('zone_id', $zone->id)->whereNull('to_date')->update(['to_date' => now()->toDateString()]);
        CollectorStint::create(['zone_id' => $zone->id, 'user_id' => $managerId, 'from_date' => now()->toDateString()]);
    }
}
