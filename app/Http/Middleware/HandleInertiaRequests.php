<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Manager\UserController;
use App\Models\User;
use App\Support\Automation;
use App\Support\Catalog;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * The bell: the user's latest 20 notifications and how many are unread, in one query
     * (every page shows it). Each row carries the unread total; no rows means none unread.
     *
     * @return array{unread: int, items: list<array<string, mixed>>}
     */
    private function notifications(User $user): array
    {
        $rows = $user->notifications()->limit(20)->select('notifications.*')
            ->selectSub($user->unreadNotifications()->reorder()->toBase()->selectRaw('count(*)'), 'unread_total')
            ->get();

        return [
            'unread' => (int) ($rows->first()->unread_total ?? 0),
            'items' => $rows->map(fn ($n) => [
                'id' => $n->id, 'kind' => $n->data['kind'] ?? '', 'title' => $n->data['title'] ?? '', 'detail' => $n->data['detail'] ?? '',
                'tone' => $n->data['tone'] ?? 'green', 'read' => $n->read_at !== null, 'at' => $n->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => app()->getLocale(),
            'auth' => [
                'user' => $request->user(),
                // Which portal this account belongs to; the UI never lets the user switch.
                'portal' => $request->user() ? ($request->user()->isTenant() ? 'tenant' : 'manager') : null,
            ],
            // Staff only: who is signed in, and the collector history of the zones they can see.
            'dbActingUser' => fn () => $request->user() && ! $request->user()->isTenant() ? [
                ...UserController::present($request->user()->loadMissing('role.permissions')),
                // What their role allows, so the menus only offer what the server accepts.
                'permissions' => array_values(array_filter(RolesAndPermissionsSeeder::PERMISSIONS, fn (string $p) => $request->user()->hasPermission($p))),
            ] : null,
            // Automatic invoicing and reminders, as saved by an administrator.
            'automation' => fn () => $request->user() && ! $request->user()->isTenant()
                ? ['billing' => Automation::billing(), 'reminders' => [...Automation::reminders(), 'templates' => (object) Automation::reminders()['templates']]] : null,
            // Administrators only: staff a payment can be recorded for (the "Collected by" field).
            'dbStaff' => fn () => $request->user()?->isAdministrator() ? Catalog::collectors() : null,
            'dbCollectorLog' => fn () => $request->user() && ! $request->user()->isTenant() ? Catalog::collectorLog($request->user()) : null,
            // The bell: the signed-in user's latest in-app notifications and how many are unread.
            'dbNotifications' => fn () => $request->user() ? $this->notifications($request->user()) : null,
            // Minutes the session lasts without a request: the browser sends the user to sign in after that.
            'sessionLifetime' => $request->user() ? (int) config('session.lifetime') : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
