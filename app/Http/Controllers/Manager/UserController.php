<?php

namespace App\Http\Controllers\Manager;

use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\BoutikFlowController;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\Messenger;
use App\Services\PhoneLoginCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends BoutikFlowController
{
    use ProfileValidationRules;

    public function index(Request $request): Response
    {
        // Only accounts allowed to manage users receive the user list.
        $canManage = $request->user()?->hasPermission('Manage users') ?? false;

        /** @var list<string> $perms */
        $perms = Permission::orderBy('id')->pluck('name')->all();

        $roles = $canManage
            ? Role::with('permissions')->orderBy('id')->get()->map(fn (Role $role) => [
                'name' => $role->name,
                'desc' => $role->description ?? '',
                'color' => $role->color,
                // One flag per permission, in the same order as `perms`.
                'on' => array_map(fn (string $p) => $role->hasPermission($p), $perms),
                // Same order: which of them the signed-in user may switch.
                'editable' => array_map(fn (string $p) => $request->user()->isAdministrator() && $role->canChangePermission($p), $perms),
            ])->all()
            : [];

        $allUsers = $canManage
            ? User::listed()->with(['role', 'tenant'])->orderByDesc('id')->get()
            : collect();
        // Tenants are customers, not staff: kept out of the Users list, in their own tab.
        // isTenant() (role name, or a linked tenant record) is the source of truth, not the
        // presented role label, so an un-roled account still linked to a tenant isn't missed.
        $users = $allUsers->reject(fn (User $u) => $u->isTenant())->map(fn (User $u) => self::present($u))->values()->all();
        $tenantUsers = $allUsers->filter(fn (User $u) => $u->isTenant())->map(fn (User $u) => self::present($u))->values()->all();
        $all = $allUsers->map(fn (User $user) => self::present($user));

        return $this->page('manager/Users', 'roles', props: [
            'canManageUsers' => $canManage,
            'perms' => $perms,
            'roles' => $roles,
            'users' => $users,
            'tenantUsers' => $tenantUsers,
            'commission' => $canManage && $request->user()->isAdministrator() ? app(CommissionController::class)->statementFor($all->pluck('id')->all()) : (object) [],
            'activity' => $canManage ? self::activityFor($all->pluck('id')->all()) : (object) [],
        ]);
    }

    /**
     * Create a back-office account (requires "Manage users").
     */
    public function store(Request $request, Messenger $messenger): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('Manage users'), 403);

        $data = $request->validate([
            'name' => $this->nameRules(),
            'title' => ['nullable', 'string', 'max:255'],
            'email' => $this->optionalEmailRules(),
            'phone' => $this->phoneRules(),
            'role' => ['required', Rule::exists('roles', 'name')->whereNot('name', 'Tenant')],
            'password' => ['required', 'string', Password::default(), 'max:100'],
            'active' => ['sometimes', 'boolean'],
            'smsAlerts' => ['sometimes', 'boolean'],
        ]);
        $this->authorizeAdministratorChange($request, null, $data['role']);
        $data = $this->withEmail($data);

        $user = User::create([
            'name' => $data['name'], 'title' => $data['title'] ?? null, 'email' => $data['email'],
            'phone' => PhoneLoginCode::normalizePhone($data['phone']), 'password' => $data['password'],
            'role_id' => Role::where('name', $data['role'])->value('id'), 'active' => $data['active'] ?? true,
            'sms_alerts' => $data['smsAlerts'] ?? true,
            // The texted password is temporary: they choose their own when they first sign in.
            'must_change_password' => true,
        ]);
        app(ActivityLogService::class)->record('user.created', "Created user {$user->name}", $user, ['role' => $data['role']]);

        // They sign in with phone + password, then an SMS code: text them the password once. A failed SMS
        // does not undo the account (it is reported; the password can be given another way).
        $sent = true;
        try {
            $messenger->send($user, __('Your Iponi Immo account'), __('Welcome to Iponi Immo. Sign in with this phone number and the password :password, then change it.', ['password' => $data['password']]));
        } catch (\Throwable $e) {
            report($e);
            $sent = false;
        }
        $channel = Messenger::channelFor($user);
        Inertia::flash('welcomeSms', ['name' => $user->name, 'phone' => $channel === Messenger::EMAIL ? $user->email : $user->phone, 'channel' => $channel, 'sent' => $sent]);

        return back();
    }

    /**
     * Update a user's details and active flag (requires "Manage users").
     */
    public function update(Request $request, User $user, Messenger $messenger): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('Manage users'), 403);

        $data = $request->validate([
            'name' => $this->nameRules(),
            'title' => ['nullable', 'string', 'max:255'],
            'email' => $this->optionalEmailRules($user->id),
            'phone' => $this->phoneRules($user->id),
            'active' => ['sometimes', 'boolean'],
            'smsAlerts' => ['sometimes', 'boolean'],
            'role' => ['sometimes', Rule::exists('roles', 'name')->whereNot('name', 'Tenant')],
            'password' => ['nullable', 'string', Password::default(), 'max:100'],
        ]);
        $this->authorizeAdministratorChange($request, $user, $data['role'] ?? null);
        // A tenant who forgot their password: only an administrator gives them a new one.
        abort_if(filled($data['password'] ?? null) && $user->isTenant() && ! $request->user()->isAdministrator(), 403);

        if (isset($data['role']) && $user->isTenant()) {
            return back()->withErrors(['role' => __('A tenant account cannot be given a staff role.')]);
        }
        if (isset($data['role']) && $user->is($request->user()) && $data['role'] !== ($user->role->name ?? null)) {
            return back()->withErrors(['role' => __('You cannot change your own role.')]);
        }
        if (isset($data['role'])) {
            $data['role_id'] = Role::where('name', $data['role'])->value('id');
        }
        unset($data['role']);
        if (empty($data['password'])) {
            unset($data['password']);
        } else {
            // A password set for someone else is temporary, like the one texted at creation.
            $data['must_change_password'] = true;
        }

        if (array_key_exists('active', $data) && ! $data['active'] && $user->is($request->user())) {
            return back()->withErrors(['active' => __('You cannot deactivate your own account.')]);
        }

        $data['phone'] = PhoneLoginCode::normalizePhone($data['phone']);
        if (array_key_exists('smsAlerts', $data)) {
            $data['sms_alerts'] = (bool) $data['smsAlerts'];
        }
        unset($data['smsAlerts']);
        $user->update($this->withEmail($data, $user));
        // A tenant is shown by the name on their tenant record: keep both the same.
        $user->tenant?->update(['contact_name' => $user->name]);

        // A new password set here goes to the user's (possibly new) phone, or by email to a tenant who gave one, in their language.
        // A failed SMS does not undo the change (it is reported).
        if (isset($data['password'])) {
            $message = __('Iponi Immo: your password has been reset. Sign in with this phone number and the temporary password :password, then choose a new one.',
                ['password' => $data['password']], $user->tenant?->language ?: null);
            try {
                $messenger->send($user->fresh(), __('Your Iponi Immo password', [], $user->tenant?->language ?: null), $message);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return back();
    }

    /**
     * Activate or deactivate one or more accounts (requires "Manage users"). Only the active flag changes,
     * so it works for accounts with missing details too. Your own account cannot be deactivated.
     */
    public function setActive(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('Manage users'), 403);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'active' => ['required', 'boolean'],
        ]);

        $ids = collect($data['ids'])->map(fn ($id) => (int) $id);
        if (! $data['active'] && $ids->contains($request->user()->id)) {
            return back()->withErrors(['active' => __('You cannot deactivate your own account.')]);
        }

        abort_if(! $request->user()->isAdministrator() && User::whereIn('id', $ids)->whereHas('role', fn ($q) => $q->where('name', 'Administrator'))->exists(), 403);
        abort_if(User::whereIn('id', $ids->reject(fn ($id) => $id === $request->user()->id))->where('is_super_admin', true)->exists(), 403);

        User::whereIn('id', $ids)->get()->each(function (User $user) use ($data) {
            if ($user->active !== (bool) $data['active']) {
                $user->update(['active' => (bool) $data['active']]);
                app(ActivityLogService::class)->record($data['active'] ? 'user.activated' : 'user.deactivated',
                    ($data['active'] ? 'Activated' : 'Deactivated')." user {$user->name}", $user);
            }
        });

        return back();
    }

    /**
     * Sign a user out everywhere: every open session ends on its next request and "remember me" stops working
     * (requires "Manage users"). Your own session is ended with Sign out instead.
     */
    public function revokeSessions(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('Manage users'), 403);
        $this->authorizeAdministratorChange($request, $user, null);
        abort_if($user->is($request->user()), 403);

        $user->forceFill(['session_version' => $user->session_version + 1, 'remember_token' => Str::random(60)])->save();
        app(ActivityLogService::class)->record('user.sessions', "Signed {$user->name} out of every device", $user);

        return back();
    }

    /**
     * Change only a user's role, from the role menu of the users list (requires "Manage users").
     * Tenants keep the Tenant role, and you cannot change your own role.
     */
    public function setRole(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('Manage users'), 403);

        $data = $request->validate([
            'role' => ['required', Rule::exists('roles', 'name')->whereNot('name', 'Tenant')],
        ]);
        $this->authorizeAdministratorChange($request, $user, $data['role']);

        if ($user->isTenant()) {
            return back()->withErrors(['role' => __('A tenant account cannot be given a staff role.')]);
        }
        if ($user->is($request->user()) && $data['role'] !== ($user->role->name ?? null)) {
            return back()->withErrors(['role' => __('You cannot change your own role.')]);
        }

        $user->update(['role_id' => Role::where('name', $data['role'])->value('id')]);
        app(ActivityLogService::class)->record('user.role', "Changed {$user->name}'s role to {$data['role']}", $user, ['role' => $data['role']]);

        return back();
    }

    /**
     * Turn one permission of a role on or off, for everyone who has that role (administrators only).
     */
    public function setRolePermission(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdministrator(), 403);

        $data = $request->validate([
            'role' => ['required', 'string', Rule::exists('roles', 'name')],
            'permission' => ['required', 'string', Rule::exists('permissions', 'name')],
            'on' => ['required', 'boolean'],
        ]);
        $role = Role::where('name', $data['role'])->firstOrFail();
        if (! $role->canChangePermission($data['permission'])) {
            return back()->withErrors(['permission' => __('This permission cannot be changed for this role.')]);
        }

        $id = Permission::where('name', $data['permission'])->value('id');
        $on = $request->boolean('on');
        $changed = $on
            ? $role->permissions()->syncWithoutDetaching([$id])['attached'] !== []
            : $role->permissions()->detach($id) > 0;
        if ($changed) {
            app(ActivityLogService::class)->record('role.permission', ($on ? 'Gave' : 'Removed')." \"{$data['permission']}\" ".($on ? 'to' : 'from')." the role {$role->name}",
                $role, ['permission' => $data['permission'], 'on' => $on]);
        }

        return back();
    }

    /**
     * "Manage users" alone does not reach administrators: only an administrator may create one, give the role,
     * or change an administrator's account (phone, password, role, active), so the permission cannot be used
     * to take over or create a more powerful account.
     */
    private function authorizeAdministratorChange(Request $request, ?User $target, ?string $role): void
    {
        // The hidden super admin is changed only by itself (or reset with `php artisan app:super-admin`).
        abort_if($target?->is_super_admin && ! $target->is($request->user()), 403);

        if ($request->user()->isAdministrator()) {
            return;
        }

        abort_if($role === 'Administrator' || $target?->isAdministrator(), 403);
    }

    /**
     * Shape a user for the Users / Profile screens.
     *
     * @return array<string, mixed>
     */
    public static function present(User $user): array
    {
        return [
            'id' => (string) $user->id,
            'name' => $user->name,
            'title' => $user->title ?? '',
            'email' => $user->hasRealEmail() ? $user->email : '',
            'phone' => $user->phone ?? '',
            'role' => $user->role->name ?? '',
            'active' => $user->active,
            'smsAlerts' => (bool) ($user->sms_alerts ?? true),
            'last' => $user->last_seen_at?->toDateString() ?? '',
            'joined' => $user->created_at?->toDateString() ?? '',
        ];
    }

    /**
     * The latest recorded actions of each given user, as the profile activity list expects them.
     *
     * @param  list<string|int>  $userIds
     * @return array<string, list<array<string, string>>>
     */
    public static function activityFor(array $userIds, int $perUser = 15): array
    {
        $kinds = ['payment' => 'payments', 'receipt' => 'payments', 'invoice' => 'invoices', 'lease' => 'leases', 'shop' => 'shops', 'zone' => 'shops', 'issue' => 'issues', 'work_order' => 'issues'];

        return ActivityLog::whereIn('user_id', $userIds)->where('action', '!=', 'auth.login')->latest('id')->limit(max(1, count($userIds)) * $perUser * 4)->get()
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->take($perUser)->map(fn (ActivityLog $l) => [
                'kind' => $kinds[Str::before($l->action, '.')] ?? 'shops',
                'action' => $l->description,
                'title' => Str::headline(str_replace('.', ' ', $l->action)),
                'detail' => '',
                'at' => $l->created_at->toIso8601String(),
            ])->values()->all())
            ->mapWithKeys(fn ($rows, $id) => [(string) $id => $rows])->all();
    }
}
