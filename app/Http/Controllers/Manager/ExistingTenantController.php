<?php

namespace App\Http\Controllers\Manager;

use App\Enums\LeaseStatus;
use App\Http\Controllers\BoutikFlowController;
use App\Models\Tenant;
use App\Services\ActivityLogService;
use App\Services\ExistingTenantImporter;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configuration › Existing tenants (administrators): tenants who rented before Iponi Immo,
 * entered with their subscription and their old debt as an opening balance.
 */
class ExistingTenantController extends BoutikFlowController
{
    public function index(Request $request): Response
    {
        $this->authorizeAdmin($request);

        // Plain joined rows, only the columns shown: one query per list and no model building,
        // so the page stays quick with hundreds of tenants and a database far from the app.
        $day = fn ($v) => $v === null ? null : substr((string) $v, 0, 10);

        $entered = DB::table('leases as l')
            ->join('shops as s', 's.id', '=', 'l.shop_id')
            ->leftJoin('zones as z', 'z.id', '=', 's.zone_id')
            ->join('tenants as t', 't.id', '=', 'l.tenant_id')
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->leftJoin('invoices as i', fn ($j) => $j->on('i.lease_id', '=', 'l.id')->where('i.kind', '=', 'opening'))
            ->whereNotNull('l.billed_until')
            ->orderByDesc('l.id')
            ->get([
                'l.id', 'l.monthly_rent', 'l.billing_cycle', 'l.start_date', 'l.billed_until', 'l.security_deposit', 'l.status',
                's.code as shop_code', 'z.name as zone', 't.slug as tenant_slug', 't.business_name', 't.contact_name',
                't.sign_in_sent_at', 'u.phone', 'i.slug as inv_slug', 'i.invoice_number', 'i.amount_due', 'i.amount_paid', 'i.due_date',
            ])
            ->unique('id')
            ->map(fn ($r) => [
                'id' => $r->id,
                'shopCode' => $r->shop_code,
                'zone' => $r->zone,
                'tenantId' => $r->tenant_slug,
                'businessName' => $r->business_name,
                'contactName' => $r->contact_name,
                'phone' => $r->phone ?? '',
                'monthlyRent' => (int) $r->monthly_rent,
                'billingCycle' => $r->billing_cycle,
                'startDate' => $day($r->start_date),
                'paidUpTo' => $day($r->billed_until),
                'caution' => (int) $r->security_deposit,
                'active' => $r->status === LeaseStatus::Active->value,
                'opening' => $r->inv_slug !== null ? [
                    'invoiceId' => $r->inv_slug, 'number' => $r->invoice_number, 'due' => (int) $r->amount_due,
                    'paid' => (int) $r->amount_paid, 'dueDate' => $day($r->due_date),
                ] : null,
                'signInSentAt' => $r->sign_in_sent_at ? Carbon::parse($r->sign_in_sent_at)->toIso8601String() : null,
            ])->values();

        $freeShops = DB::table('shops as s')
            ->leftJoin('zones as z', 'z.id', '=', 's.zone_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('leases')
                ->whereColumn('leases.shop_id', 's.id')->where('leases.status', LeaseStatus::Active->value))
            ->orderBy('s.code')
            ->get(['s.code', 'z.name as zone', 's.monthly_rent'])
            ->map(fn ($s) => ['code' => $s->code, 'zone' => $s->zone, 'monthlyRent' => (int) $s->monthly_rent]);

        $tenantChoices = DB::table('tenants as t')
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->orderBy('t.business_name')
            ->get(['t.slug', 't.business_name', 'u.phone'])
            ->map(fn ($t) => ['id' => $t->slug, 'businessName' => $t->business_name, 'phone' => $t->phone ?? '']);

        return $this->page('manager/ExistingTenants', 'existing-tenants', props: [
            'entered' => $entered,
            'freeShops' => $freeShops,
            'tenantChoices' => $tenantChoices,
        ]);
    }

    /** Save one tenant (the form) or a whole spreadsheet: all rows or none. */
    public function store(Request $request, ExistingTenantImporter $importer): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $request->validate(['rows' => ['required', 'array', 'min:1', 'max:500'], 'rows.*' => ['array']]);

        $leases = $importer->import($request->input('rows'), $request->user());
        Inertia::flash('existingTenants', ['saved' => count($leases)]);

        return back();
    }

    /** Text tenants a new temporary password so they can sign in (they choose their own on first sign-in). */
    public function sendSignIn(Request $request, SmsSender $sms, ActivityLogService $activity): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['tenants' => ['required', 'array', 'min:1', 'max:200'], 'tenants.*' => ['string', 'max:100']]);

        $sent = 0;
        $failed = [];
        foreach (Tenant::with('user')->whereIn('slug', $data['tenants'])->get() as $tenant) {
            $user = $tenant->user;
            if (! $user?->phone) {
                $failed[] = $tenant->business_name;

                continue;
            }
            $password = Str::password(10, symbols: false);
            try {
                $sms->send($user->phone, __('Welcome to Iponi Immo. Sign in with this phone number and the password :password, then change it.', ['password' => $password], $tenant->language ?: null));
            } catch (\Throwable $e) {
                report($e);
                $failed[] = $tenant->business_name;

                continue;
            }
            $user->update(['password' => $password, 'must_change_password' => true]);
            $tenant->update(['sign_in_sent_at' => now()]);
            $activity->record('tenant.sign_in_sent', "Texted sign-in details to {$tenant->business_name}", $tenant);
            $sent++;
        }

        Inertia::flash('signIn', ['sent' => $sent, 'failed' => $failed]);

        return back();
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->isAdministrator(), 403);
    }
}
