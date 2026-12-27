<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BoutikFlowController;
use App\Models\ActivityLog;
use App\Models\Issue;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Response;

class ActivityController extends BoutikFlowController
{
    /** How many of the latest log rows the page receives. */
    private const LIMIT = 500;

    private const KINDS = [
        'payment' => 'payment', 'receipt' => 'payment', 'invoice' => 'invoice', 'lease' => 'lease',
        'shop' => 'shop', 'zone' => 'shop', 'issue' => 'issue', 'work_order' => 'operation',
    ];

    public function index(Request $request): Response
    {
        return $this->page('manager/Activity', 'activity', props: [
            ...$this->fullCatalog($request),
            'dbActivity' => $entries = $this->entries($request),
            'activityIssues' => $this->issues($entries),
        ]);
    }

    /**
     * The issues the log talks about, so an expanded row can summarise the issue's whole history.
     *
     * @param  list<array<string, mixed>>  $entries
     * @return array<int, array<string, mixed>>
     */
    private function issues(array $entries): array
    {
        $ids = collect($entries)->pluck('issueId')->filter()->unique()->values();
        $val = fn ($v) => is_object($v) ? $v->value : (string) $v;

        return Issue::with('shop.zone', 'reporter:id,name', 'assignee:id,name')->whereIn('id', $ids)->get()->mapWithKeys(fn (Issue $i) => [$i->id => [
            'id' => $i->id, 'title' => $i->title, 'detail' => (string) $i->detail,
            'category' => $val($i->category), 'severity' => $val($i->severity), 'status' => $val($i->status),
            'shop' => $i->shop?->code ?? '', 'zone' => $i->shop?->zone?->name ?? '',
            'reporter' => $i->reporter?->name ?? '', 'assignee' => $i->assignee?->name ?? '',
            'openedAt' => $i->created_at?->toIso8601String(), 'resolvedAt' => $i->resolved_at?->toIso8601String(),
        ]])->all();
    }

    /**
     * The newest rows of the activity log. Administrators see everything; other staff only their own actions.
     *
     * @return list<array<string, mixed>>
     */
    private function entries(Request $request): array
    {
        $user = $request->user();

        return ActivityLog::with('user:id,name')
            ->where('action', '!=', 'auth.login')
            ->when(! $user->isAdministrator(), fn ($q) => $q->where('user_id', $user->id))
            ->latest('id')->limit(self::LIMIT)->get()
            ->map(function (ActivityLog $l) {
                $p = $l->properties ?? [];
                preg_match('/shop ([A-Za-z0-9-]+)/', $l->description, $m);

                return [
                    'id' => $l->id,
                    'at' => $l->created_at->toIso8601String(),
                    'kind' => self::KINDS[Str::before($l->action, '.')] ?? 'shop',
                    'title' => $l->description,
                    'by' => $l->user->name ?? __('System'),
                    'shop' => (string) ($p['shop'] ?? $p['code'] ?? $m[1] ?? ''),
                    'tenant' => (string) ($p['tenant'] ?? ''),
                    'amount' => isset($p['amount']) ? (int) $p['amount'] : (isset($p['amount_due']) ? (int) $p['amount_due'] : null),
                    'ref' => (string) ($p['invoice'] ?? $p['code'] ?? 'LOG-'.$l->id),
                    'action' => $l->action,
                    'issueId' => $l->subject_type === (new Issue)->getMorphClass() ? (int) $l->subject_id : null,
                    'changes' => $p['changes'] ?? null,
                    'internal' => (bool) ($p['internal'] ?? false),
                ];
            })->all();
    }
}
