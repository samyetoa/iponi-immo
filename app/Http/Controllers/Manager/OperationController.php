<?php

namespace App\Http\Controllers\Manager;

use App\Enums\OpStatus;
use App\Enums\OpType;
use App\Enums\Priority;
use App\Http\Controllers\BoutikFlowController;
use App\Models\Shop;
use App\Models\WorkOrder;
use App\Services\ActivityLogService;
use App\Services\StringSanitizationService;
use App\Support\Catalog;
use App\Support\OperationChecklists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class OperationController extends BoutikFlowController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return $this->page('manager/Operations', 'operations', props: [
            'dbZones' => Catalog::zones($user),
            'dbShops' => Catalog::shops($user),
            'dbOrders' => Catalog::workOrders($user),
        ]);
    }

    public function store(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity): RedirectResponse
    {
        // Read-only accounts (Viewer) may look at issues and work orders, not change them.
        abort_if($request->user()->isReadOnly(), 403);
        $request->merge([
            'title' => $sanitizer->sanitize($request->input('title')),
            'notes' => $sanitizer->sanitize($request->input('notes')) ?: null,
            'vendor' => $sanitizer->sanitize($request->input('vendor')) ?: null,
        ]);

        $validated = $request->validate([
            'shopId' => ['required', 'string', 'regex:/^shop-[a-z0-9]+$/'],
            'type' => ['required', Rule::enum(OpType::class)],
            'title' => ['required', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'priority' => ['required', Rule::enum(Priority::class)],
            'vendor' => ['sometimes', 'nullable', 'string', 'max:255'],
            'scheduledFor' => ['sometimes', 'nullable', 'date'],
            'cost' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000000'],
        ], [], ['shopId' => 'shop', 'scheduledFor' => 'scheduled date']);

        $shop = $this->shopFor($request, $validated['shopId']);
        $scheduled = $validated['scheduledFor'] ?? null;

        $order = WorkOrder::create([
            'shop_id' => $shop->id,
            'type' => $validated['type'],
            'title' => $validated['title'],
            'notes' => $validated['notes'] ?? null,
            'priority' => $validated['priority'],
            'vendor' => $validated['vendor'] ?? null,
            'scheduled_for' => $scheduled,
            'cost' => $validated['cost'] ?? 0,
            'status' => $scheduled && $scheduled > now()->toDateString() ? OpStatus::Scheduled : OpStatus::Open,
            'created_by' => $request->user()->id,
        ]);

        foreach (OperationChecklists::for($order->type->value) as $label) {
            $order->checklistItems()->create(['label' => $label, 'done' => false]);
        }

        $activity->record('work_order.created', "Created work order \"{$order->title}\" for shop {$shop->code}", $order, ['type' => $order->type, 'priority' => $order->priority, 'shop' => $shop->code]);

        return back();
    }

    /**
     * Change the status and/or tick checklist items.
     */
    public function update(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity, WorkOrder $workOrder): RedirectResponse
    {
        // Read-only accounts (Viewer) may look at issues and work orders, not change them.
        abort_if($request->user()->isReadOnly(), 403);
        abort_unless($request->user()->canAccessZone($workOrder->shop->zone_id), 403);

        foreach (['title', 'notes', 'vendor'] as $field) {
            if ($request->has($field)) {
                $request->merge([$field => $sanitizer->sanitize($request->input($field)) ?: null]);
            }
        }

        $validated = $request->validate([
            'status' => ['sometimes', Rule::enum(OpStatus::class)],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'priority' => ['sometimes', Rule::enum(Priority::class)],
            'vendor' => ['sometimes', 'nullable', 'string', 'max:255'],
            'scheduledFor' => ['sometimes', 'nullable', 'date'],
            'cost' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000000'],
            'checklist' => ['sometimes', 'array', 'max:50'],
            'checklist.*.label' => ['required_with:checklist', 'string', 'max:255'],
            'checklist.*.done' => ['required_with:checklist', 'boolean'],
        ]);

        $details = array_filter([
            'title' => $validated['title'] ?? null,
            'priority' => $validated['priority'] ?? null,
        ], fn ($v) => $v !== null);
        foreach (['notes' => 'notes', 'vendor' => 'vendor', 'scheduledFor' => 'scheduled_for'] as $in => $col) {
            if (array_key_exists($in, $validated)) {
                $details[$col] = $validated[$in];
            }
        }
        if (array_key_exists('cost', $validated)) {
            $details['cost'] = $validated['cost'] ?? 0;
        }
        if ($details) {
            $workOrder->update($details);
        }

        foreach ($validated['checklist'] ?? [] as $row) {
            $workOrder->checklistItems()->where('label', $row['label'])->update(['done' => $row['done']]);
        }

        if (isset($validated['status'])) {
            $status = OpStatus::from($validated['status']);
            $workOrder->update(['status' => $status, 'completed_at' => $status === OpStatus::Done ? now()->toDateString() : null]);

            if ($status === OpStatus::Done) {
                $workOrder->checklistItems()->update(['done' => true]);
            }
        }

        $activity->record('work_order.updated', "Updated work order \"{$workOrder->title}\"", $workOrder, [
            'changes' => $activity->changes($workOrder),
            'checklist' => $validated['checklist'] ?? null,
        ]);

        return back();
    }

    private function shopFor(Request $request, string $key): Shop
    {
        $code = Shop::query()->get(['id', 'code', 'zone_id'])
            ->first(fn (Shop $s) => 'shop-'.strtolower(str_replace('-', '', $s->code)) === $key);

        if (! $code || ! $request->user()->canAccessZone($code->zone_id)) {
            throw ValidationException::withMessages(['shopId' => __('You cannot add work orders for this shop.')]);
        }

        return $code;
    }
}
