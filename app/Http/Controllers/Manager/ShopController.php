<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BoutikFlowController;
use App\Models\Shop;
use App\Models\Zone;
use App\Services\ActivityLogService;
use App\Services\OccupancyPdf;
use App\Services\StringSanitizationService;
use App\Support\Catalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class ShopController extends BoutikFlowController
{
    public function show(Request $request, string $id): Response
    {
        return $this->page('manager/Shops', 'shops', props: ['shopId' => $id, ...$this->catalog($request)]);
    }

    /** Shop occupation by zone, as a PDF (optionally for one zone: ?zone=slug). */
    public function occupancyPdf(Request $request, OccupancyPdf $report): \Illuminate\Http\Response
    {
        return response($report->render($request->user(), $request->query('zone') ? (string) $request->query('zone') : null), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="occupancy-'.now()->format('Y-m-d').'.pdf"',
        ]);
    }

    public function index(Request $request): Response
    {
        return $this->page('manager/Shops', 'shops', props: $this->catalog($request));
    }

    public function store(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity): RedirectResponse
    {
        $shop = new Shop(['status' => 'available', ...$this->validated($request, $sanitizer)]);
        $shop->save();
        $activity->record('shop.created', "Added shop {$shop->code}", $shop, ['code' => $shop->code, 'zone_id' => $shop->zone_id, 'monthly_rent' => $shop->monthly_rent]);

        return back();
    }

    public function update(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity, Shop $shop): RedirectResponse
    {
        abort_unless($request->user()->canAccessZone($shop->zone_id), 403);
        $shop->update($this->validated($request, $sanitizer, $shop));
        $activity->record('shop.updated', "Updated shop {$shop->code}", $shop, ['changes' => $activity->changes($shop)]);

        return back();
    }

    /**
     * Needs the "Manage shops" permission and access to the target zone.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, StringSanitizationService $sanitizer, ?Shop $shop = null): array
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
            'cautionMonths' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:12'],
            'category' => ['sometimes', 'nullable', 'in:room,shop,apartment,building'],
        ], [
            'code.regex' => __('The shop code may only contain letters, digits and dashes.'),
            'code.unique' => __('A shop with this code already exists.'),
        ], ['complexId' => 'zone', 'areaSqm' => 'area', 'monthlyRent' => 'monthly rent', 'minMonths' => 'minimum months', 'cautionMonths' => 'caution months']);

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
            'category' => $validated['category'] ?? $shop?->category ?? 'shop',
            'block' => $validated['block'] ?? null,
            'floor' => $validated['floor'] ?? null,
            'area_sqm' => $validated['areaSqm'],
            'monthly_rent' => $validated['monthlyRent'],
            'caution_months' => $validated['cautionMonths'] ?? $shop?->caution_months ?? 2,
            'min_months' => $validated['minMonths'] ?? $shop?->min_months,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function catalog(Request $request): array
    {
        return [
            'dbZones' => Catalog::zones($request->user()),
            'dbShops' => Catalog::shops($request->user()),
            'dbCollectors' => Catalog::collectorsFor($request->user()),
            'dbTenants' => Catalog::tenants($request->user()),
            'dbLeases' => Catalog::leases($request->user()),
            'dbInvoices' => Catalog::invoices($request->user()),
            'dbReceipts' => Catalog::receipts($request->user()),
            'dbIssues' => Catalog::issues($request->user()),
        ];
    }
}
