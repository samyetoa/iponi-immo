<?php

namespace App\Http\Controllers\Manager;

use App\Enums\ReminderChannel;
use App\Enums\ReminderLevel;
use App\Http\Controllers\BoutikFlowController;
use App\Models\Invoice;
use App\Services\BillingNotifier;
use App\Support\Catalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReminderController extends BoutikFlowController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return $this->page('manager/Reminders', 'reminders', props: [
            'dbZones' => Catalog::zones($user),
            'dbShops' => Catalog::shops($user),
            'dbTenants' => Catalog::tenants($user),
            'dbLeases' => Catalog::leases($user),
            'dbInvoices' => Catalog::invoices($user),
            'dbReceipts' => Catalog::receipts($user),
            'dbReminders' => Catalog::reminders($user),
        ]);
    }

    /**
     * Send reminders from the Reminders page: each selected unpaid invoice's tenant gets the reminder by SMS
     * and/or email. Only invoices in the zones the user can see are reminded.
     */
    public function store(Request $request, BillingNotifier $notifier): RedirectResponse
    {
        // Texting and emailing tenants about what they owe is billing work: read-only roles (Viewer) may not.
        abort_unless($request->user()->hasPermission('Record payments'), 403);

        $data = $request->validate([
            'invoices' => ['required', 'array', 'min:1', 'max:500'],
            'invoices.*' => ['string', 'max:100'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [Rule::enum(ReminderChannel::class)],
            'level' => ['nullable', 'string', Rule::in(['auto', ...array_map(fn (ReminderLevel $l) => $l->value, ReminderLevel::cases())])],
            // With level "auto": the level the page picked for each invoice (from its own day thresholds).
            'levels' => ['nullable', 'array'],
            'levels.*' => [Rule::enum(ReminderLevel::class)],
            'message' => ['nullable', 'string', 'max:480'],
        ]);

        $visible = collect(Catalog::invoices($request->user()))->pluck('id')->all();
        $wanted = array_values(array_intersect($data['invoices'], $visible));
        $level = ($data['level'] ?? 'auto') === 'auto' ? null : ReminderLevel::from($data['level']);

        $reminded = 0;
        $failed = 0;
        foreach ($wanted as $ref) {
            $invoice = str_starts_with($ref, 'inv-') && ctype_digit(substr($ref, 4))
                ? Invoice::where('slug', $ref)->orWhere('id', (int) substr($ref, 4))->first()
                : Invoice::where('slug', $ref)->first();
            if (! $invoice || $invoice->balance() <= 0) {
                continue;
            }

            $invoiceLevel = $level ?? (isset($data['levels'][$ref]) ? ReminderLevel::from($data['levels'][$ref]) : null);
            $sent = $notifier->remindInvoice($invoice, $invoiceLevel, $data['channels'], $data['message'] ?? null, $request->user());
            $sent === [] ? $failed++ : $reminded++;
        }

        Inertia::flash('reminders', ['sent' => $reminded, 'failed' => $failed]);

        return back()->with('reminders', ['sent' => $reminded, 'failed' => $failed]);
    }
}
