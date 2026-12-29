<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BoutikFlowController;
use App\Models\CommissionBeneficiary;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

/** Who receives the management commission, at what share, and over which period. */
class CommissionBeneficiaryController extends BoutikFlowController
{
    public function index(Request $request): Response
    {
        $this->authorizeAdmin($request);

        return $this->page('manager/CommissionBeneficiaries', 'commission-rates', props: [
            ...$this->fullCatalog($request),
            'assignments' => CommissionBeneficiary::with('user')->orderByDesc('starts_on')->orderByDesc('id')->get()
                ->map(fn (CommissionBeneficiary $b) => [
                    'id' => $b->id,
                    'userId' => $b->user_id,
                    'name' => $b->user->name,
                    'type' => $b->user->admin_type,
                    'rate' => (float) $b->rate,
                    'startsOn' => $b->starts_on->toDateString(),
                    'endsOn' => $b->ends_on?->toDateString(),
                ])->values(),
            'admins' => User::listed()->whereHas('role', fn ($q) => $q->where('name', 'Administrator'))
                ->where('active', true)->orderBy('name')
                ->get(['id', 'name', 'admin_type'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'type' => $u->admin_type])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $this->save($request, new CommissionBeneficiary);

        return back();
    }

    public function update(Request $request, CommissionBeneficiary $beneficiary): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $this->save($request, $beneficiary);

        return back();
    }

    public function destroy(Request $request, CommissionBeneficiary $beneficiary): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $beneficiary->delete();

        return back();
    }

    /** End (as of today) or delete several rates at once. */
    public function bulk(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:commission_beneficiaries,id'],
            'action' => ['required', 'in:end,delete'],
        ]);

        $rows = CommissionBeneficiary::whereIn('id', $data['ids']);
        if ($data['action'] === 'delete') {
            $rows->delete();
        } else {
            $today = now()->toDateString();
            // Only rates still running are closed; a rate that has not started yet is left alone.
            $rows->where('starts_on', '<=', $today)
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>', $today))
                ->update(['ends_on' => $today]);
        }

        return back();
    }

    private function save(Request $request, CommissionBeneficiary $b): void
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'rate' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);
        abort_unless(User::find($data['user_id'])?->isAdministrator(), 422, 'Only administrators can receive commission.');

        // An administrator cannot have two rates over the same period.
        $from = $data['starts_on'];
        $to = $data['ends_on'] ?? '9999-12-31';
        $others = CommissionBeneficiary::when($b->exists, fn ($q) => $q->whereKeyNot($b->id))->get();
        foreach ($others as $o) {
            if ($o->user_id === (int) $data['user_id'] && $o->starts_on->toDateString() <= $to && ($o->ends_on?->toDateString() ?? '9999-12-31') >= $from) {
                throw ValidationException::withMessages(['user_id' => __('This administrator already has a rate over part of that period.')]);
            }
        }

        $b->fill([
            'user_id' => $data['user_id'],
            'rate' => $data['rate'],
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'] ?? null,
        ])->save();
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->isAdministrator(), 403);
    }
}
