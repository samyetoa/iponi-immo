<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Manager\UserController;
use App\Support\Catalog;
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
            'dbActingUser' => fn () => $request->user() && ! $request->user()->isTenant() ? UserController::present($request->user()->loadMissing('role')) : null,
            // Administrators only: staff a payment can be recorded for (the "Collected by" field).
            'dbStaff' => fn () => $request->user()?->isAdministrator() ? Catalog::collectors() : null,
            'dbCollectorLog' => fn () => $request->user() && ! $request->user()->isTenant() ? Catalog::collectorLog($request->user()) : null,
            // The bell: the signed-in user's latest in-app notifications and how many are unread.
            'dbNotifications' => fn () => $request->user() ? [
                'unread' => $request->user()->unreadNotifications()->count(),
                'items' => $request->user()->notifications()->latest()->limit(20)->get()->map(fn ($n) => [
                    'id' => $n->id, 'kind' => $n->data['kind'] ?? '', 'title' => $n->data['title'] ?? '', 'detail' => $n->data['detail'] ?? '',
                    'tone' => $n->data['tone'] ?? 'green', 'read' => $n->read_at !== null, 'at' => $n->created_at->toIso8601String(),
                ])->all(),
            ] : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
