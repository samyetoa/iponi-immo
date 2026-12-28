<?php

namespace App\Http\Controllers\Manager;

use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\BoutikFlowController;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\PhoneLoginCode;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
            ])->all()
            : [];

        $allUsers = $canManage
            ? User::with(['role', 'tenant'])->orderBy('id')->get()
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
    public function store(Request $request, SmsSender $sms): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('Manage users'), 403);

        $data = $request->validate([
            'name' => $this->nameRules(),
            'title' => ['nullable', 'string', 'max:255'],
            'email' => $this->emailRules(),
            'phone' => $this->phoneRules(),
            'role' => ['required', Rule::exists('roles', 'name')->whereNot('name', 'Tenant')],
            'password' => ['required', 'string', 'min:8', 'max:100'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $user = User::create([
            'name' => $data['name'], 'title' => $data['title'] ?? null, 'email' => $data['email'],
            'phone' => PhoneLoginCode::normalizePhone($data['phone']), 'password' => $data['password'],
            'role_id' => Role::where('name', $data['role'])->value('id'), 'active' => $data['active'] ?? true,
        ]);
        app(ActivityLogService::class)->record('user.created', "Created user {$user->name}", $user, ['role' => $data['role']]);

        // They sign in with phone + password, then an SMS code: text them the password once. A failed SMS
        // does not undo the account (it is reported; the password can be given another way).
        try {
            $sms->send($user->phone, __('Welcome to Iponi Immo. Sign in with this phone number and the password :password, then change it.', ['password' => $data['password']]));
        } catch (\Throwable $e) {
            report($e);
        }

        return back();
    }

    /**
     * Update a user's details and active flag (requires "Manage users").
     */
    public function update(Request $request, User $user, SmsSender $sms): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('Manage users'), 403);

        $data = $request->validate([
            'name' => $this->nameRules(),
            'title' => ['nullable', 'string', 'max:255'],
            'email' => $this->emailRules($user->id),
            'phone' => $this->phoneRules($user->id),
            'active' => ['sometimes', 'boolean'],
            'role' => ['sometimes', Rule::exists('roles', 'name')->whereNot('name', 'Tenant')],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
        ]);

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
        }

        if (array_key_exists('active', $data) && ! $data['active'] && $user->is($request->user())) {
            return back()->withErrors(['active' => __('You cannot deactivate your own account.')]);
        }

        $data['phone'] = PhoneLoginCode::normalizePhone($data['phone']);
        $user->update($data);

        // A new password set here is texted to the user's (possibly new) phone; a tenant gets it in their language.
        // A failed SMS does not undo the change (it is reported).
        if (isset($data['password'])) {
            $message = __('Iponi Immo: your password has been changed. Sign in with this phone number and the password :password.',
                ['password' => $data['password']], $user->tenant?->language ?: null);
            try {
                $sms->send($user->phone, $message);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return back();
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
            'email' => $user->email,
            'phone' => $user->phone ?? '',
            'role' => $user->role->name ?? '',
            'active' => $user->active,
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
