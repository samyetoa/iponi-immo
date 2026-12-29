<?php

namespace App\Http\Controllers\Manager;

use App\Enums\IssueCategory;
use App\Enums\IssueStatus;
use App\Enums\Severity;
use App\Http\Controllers\BoutikFlowController;
use App\Models\Issue;
use App\Models\Shop;
use App\Services\ActivityLogService;
use App\Services\StringSanitizationService;
use App\Support\Catalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class IssueController extends BoutikFlowController
{
    private const MAX_PHOTOS = 6;

    public function index(Request $request): Response
    {
        $user = $request->user();

        return $this->page('manager/Issues', 'issues', props: [
            'dbZones' => Catalog::zones($user),
            'dbShops' => Catalog::shops($user),
            'dbTenants' => Catalog::tenants($user),
            'dbCollectors' => Catalog::collectors(),
            'dbIssues' => Catalog::issues($user),
        ]);
    }

    public function store(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity): RedirectResponse
    {
        // Read-only accounts (Viewer) may look at issues and work orders, not change them.
        abort_if($request->user()->isReadOnly(), 403);
        $request->merge([
            'title' => $sanitizer->sanitize($request->input('title')),
            'detail' => $sanitizer->sanitize($request->input('detail')) ?: null,
        ]);

        $data = $request->validate([
            'shopId' => ['required', 'string', 'regex:/^shop-[a-z0-9]+$/'],
            'title' => ['required', 'string', 'max:255'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'category' => ['required', Rule::enum(IssueCategory::class)],
            'severity' => ['required', Rule::enum(Severity::class)],
            'photos' => ['sometimes', 'array', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['string', 'starts_with:data:image/'],
        ], [], ['shopId' => 'shop']);

        $shop = $this->shopFor($request, $data['shopId']);

        $issue = Issue::create([
            'shop_id' => $shop->id,
            'title' => $data['title'],
            'detail' => $data['detail'] ?? null,
            'category' => $data['category'],
            'severity' => $data['severity'],
            'status' => IssueStatus::Open,
            'reported_by' => $request->user()->id,
            'assigned_to' => $shop->zone->manager_id,
            'photos' => $this->storePhotos($data['photos'] ?? []),
        ]);

        $activity->record('issue.created', "Recorded issue \"{$issue->title}\" for shop {$shop->code}", $issue, ['category' => $issue->category, 'severity' => $issue->severity, 'shop' => $shop->code]);

        return back();
    }

    /**
     * Change the status, severity, assignee or the details of an issue.
     */
    public function update(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity, Issue $issue): RedirectResponse
    {
        // Read-only accounts (Viewer) may look at issues and work orders, not change them.
        abort_if($request->user()->isReadOnly(), 403);
        abort_unless($request->user()->canAccessZone($issue->shop->zone_id), 403);

        foreach (['title', 'detail'] as $field) {
            if ($request->has($field)) {
                $request->merge([$field => $sanitizer->sanitize($request->input($field)) ?: null]);
            }
        }

        $data = $request->validate([
            'status' => ['sometimes', Rule::enum(IssueStatus::class)],
            'severity' => ['sometimes', Rule::enum(Severity::class)],
            'category' => ['sometimes', Rule::enum(IssueCategory::class)],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'assignedTo' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')],
            'photos' => ['sometimes', 'array', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['string'],
        ]);

        $changes = array_filter([
            'title' => $data['title'] ?? null,
            'category' => $data['category'] ?? null,
            'severity' => $data['severity'] ?? null,
        ], fn ($v) => $v !== null);
        if (array_key_exists('detail', $data)) {
            $changes['detail'] = $data['detail'];
        }
        if (array_key_exists('assignedTo', $data)) {
            $changes['assigned_to'] = $data['assignedTo'];
        }
        if (isset($data['status'])) {
            $status = IssueStatus::from($data['status']);
            $changes['status'] = $status;
            $changes['resolved_at'] = $status === IssueStatus::Resolved ? now()->toDateString() : null;
        }
        if (isset($data['photos'])) {
            $changes['photos'] = $this->syncPhotos($issue, $data['photos']);
        }

        $issue->update($changes);

        $activity->record('issue.updated', "Updated issue \"{$issue->title}\"", $issue, ['changes' => $activity->changes($issue)]);

        return back();
    }

    public function comment(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity, Issue $issue): RedirectResponse
    {
        // Read-only accounts (Viewer) may look at issues and work orders, not change them.
        abort_if($request->user()->isReadOnly(), 403);
        abort_unless($request->user()->canAccessZone($issue->shop->zone_id), 403);

        $request->merge(['text' => $sanitizer->sanitize($request->input('text'))]);
        $data = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
            'internal' => ['sometimes', 'boolean'],
        ]);

        $issue->comments()->create([
            'user_id' => $request->user()->id,
            'text' => $data['text'],
            'internal' => (bool) ($data['internal'] ?? false),
        ]);

        $activity->record('issue.commented', "Commented on issue \"{$issue->title}\"", $issue, ['internal' => (bool) ($data['internal'] ?? false)]);

        return back();
    }

    /**
     * Keep the photos that are already stored (sent back as URLs) and save new ones (data URLs).
     *
     * @param  list<string>  $incoming
     * @return list<string>
     */
    private function syncPhotos(Issue $issue, array $incoming): array
    {
        $kept = [];
        foreach ($issue->photos ?? [] as $path) {
            if (in_array(Storage::disk('public')->url($path), $incoming, true)) {
                $kept[] = $path;
            } else {
                Storage::disk('public')->delete($path);
            }
        }

        $new = array_filter($incoming, fn ($p) => str_starts_with($p, 'data:image/'));

        return array_slice([...$kept, ...$this->storePhotos($new)], 0, self::MAX_PHOTOS);
    }

    /**
     * @param  list<string>  $dataUrls
     * @return list<string>
     */
    private function storePhotos(array $dataUrls): array
    {
        $paths = [];
        foreach ($dataUrls as $url) {
            if (! preg_match('#^data:image/(jpeg|png|webp);base64,(.+)$#', $url, $m)) {
                continue;
            }
            $bytes = base64_decode($m[2], true);
            if ($bytes === false || strlen($bytes) > 4 * 1024 * 1024) {
                continue;
            }
            $path = 'issues/'.bin2hex(random_bytes(12)).'.'.($m[1] === 'jpeg' ? 'jpg' : $m[1]);
            Storage::disk('public')->put($path, $bytes);
            $paths[] = $path;
        }

        return $paths;
    }

    private function shopFor(Request $request, string $key): Shop
    {
        $shop = Shop::query()->with('zone')
            ->get()->first(fn (Shop $s) => 'shop-'.strtolower(str_replace('-', '', $s->code)) === $key);

        if (! $shop || ! $request->user()->canAccessZone($shop->zone_id)) {
            throw ValidationException::withMessages(['shopId' => __('You cannot record issues for this shop.')]);
        }

        return $shop;
    }
}
