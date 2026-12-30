<?php

namespace App\Http\Controllers\Manager;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\BoutikFlowController;
use App\Models\Permission;
use App\Models\Role;
use App\Services\PhoneLoginCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

class ProfileController extends BoutikFlowController
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    public function index(Request $request): Response
    {
        $user = $request->user()->load('role');

        /** @var list<string> $perms */
        $perms = Permission::orderBy('id')->pluck('name')->all();

        $roles = Role::with('permissions')->orderBy('id')->get()->map(fn (Role $role) => [
            'name' => $role->name,
            'desc' => $role->description ?? '',
            'color' => $role->color,
            'on' => array_map(fn (string $p) => $role->hasPermission($p), $perms),
        ])->all();

        return $this->page('manager/Profile', 'profile', props: [
            'profile' => UserController::present($user),
            'perms' => $perms,
            'roles' => $roles,
            'commission' => app(CommissionController::class)->statementFor([$user->id])[(string) $user->id] ?? null,
            'activity' => UserController::activityFor([$user->id])[(string) $user->id] ?? [],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => $this->nameRules(),
            'title' => ['nullable', 'string', 'max:255'],
            'email' => $this->optionalEmailRules($user->id),
            'phone' => $this->phoneRules($user->id),
        ]);
        $data['phone'] = PhoneLoginCode::normalizePhone($data['phone']);

        $user->update($this->withEmail($data, $user));

        return back();
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => $this->currentPasswordRules(),
            // A new password, not the temporary one again.
            'password' => [...$this->passwordRules(), 'different:current_password'],
        ]);

        $request->user()->update(['password' => $data['password'], 'must_change_password' => false]);

        return back();
    }
}
