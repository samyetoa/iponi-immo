<?php

namespace App\Http\Controllers\Tenant;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\BoutikFlowController;
use App\Models\Issue;
use App\Models\Receipt;
use App\Services\ActivityLogService;
use App\Services\PhoneLoginCode;
use App\Services\StringSanitizationService;
use App\Support\Catalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Response;

/**
 * The tenant portal. Tenants only read their own data; the only things they can do are
 * comment on the issues of their shops, download their receipts as PDF and keep their own account up to date.
 */
class PortalController extends BoutikFlowController
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    private function portal(string $component, string $tab, Request $request, array $props = []): Response
    {
        return $this->page($component, $tab, 'tenant', [...Catalog::tenantPortal($request->user()), ...$props]);
    }

    public function dashboard(Request $request): Response
    {
        return $this->portal('tenant/Dashboard', 'dashboard', $request);
    }

    public function shops(Request $request): Response
    {
        return $this->portal('tenant/Shops', 'my-shops', $request);
    }

    public function invoices(Request $request): Response
    {
        return $this->portal('tenant/Invoices', 'invoices', $request);
    }

    public function receipt(Request $request, string $id): Response
    {
        return $this->portal('tenant/Receipts', 'receipts', $request, ['receiptId' => $id]);
    }

    public function invoicePay(Request $request, string $id): Response
    {
        return $this->portal('tenant/Invoices', 'invoices', $request, ['invoiceId' => $id]);
    }

    public function subscriptions(Request $request): Response
    {
        return $this->portal('tenant/Subscriptions', 'subscriptions', $request);
    }

    public function profile(Request $request): Response
    {
        return $this->portal('tenant/Profile', 'profile', $request);
    }

    public function issues(Request $request): Response
    {
        return $this->portal('tenant/Issues', 'issues', $request);
    }

    public function receipts(Request $request): Response
    {
        return $this->portal('tenant/Receipts', 'receipts', $request);
    }

    /** Comment on an issue of one of my shops (always visible to the administration). */
    public function comment(Request $request, StringSanitizationService $sanitizer, ActivityLogService $activity, Issue $issue): RedirectResponse
    {
        $tenant = $request->user()->tenant;
        abort_unless($tenant && $issue->shop->leases()->where('tenant_id', $tenant->id)->exists(), 403);

        $request->merge(['text' => $sanitizer->sanitize($request->input('text'))]);
        $data = $request->validate(['text' => ['required', 'string', 'max:2000']]);

        $issue->comments()->create(['user_id' => $request->user()->id, 'text' => $data['text'], 'internal' => false]);
        $activity->record('issue.commented', "Tenant commented on issue \"{$issue->title}\"", $issue);

        return back();
    }

    /** Update my contact details. The business name and category are managed by the administration. */
    public function updateProfile(Request $request, StringSanitizationService $sanitizer): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->tenant, 403);

        $request->merge(['contactName' => $sanitizer->sanitize($request->input('contactName'))]);
        $data = $request->validate([
            'contactName' => $this->nameRules(),
            'email' => $this->emailRules($user->id),
            'phone' => $this->phoneRules($user->id),
        ], [], ['contactName' => 'contact name']);

        $user->update(['email' => $data['email'], 'phone' => PhoneLoginCode::normalizePhone($data['phone'])]);
        $user->tenant->update(['contact_name' => $data['contactName']]);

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

    /** One of my receipts as a PDF. */
    public function receiptPdf(Request $request, string $id): HttpResponse
    {
        $receipt = $this->myReceipts($request)->whereKey((int) preg_replace('/\D/', '', $id))->firstOrFail();

        return $this->pdf([$receipt], $receipt->receipt_number.'.pdf');
    }

    /** All my receipts (or the ones matching ?ids=1,2) in one PDF, one page each. */
    public function receiptsPdf(Request $request): HttpResponse
    {
        $query = $this->myReceipts($request)->orderByDesc('paid_at');
        if ($ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids'))))) {
            $query->whereKey($ids);
        }
        $receipts = $query->get();
        abort_if($receipts->isEmpty(), 404);

        return $this->pdf($receipts->all(), 'boutikflow-receipts.pdf');
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Receipt> */
    private function myReceipts(Request $request)
    {
        $tenant = $request->user()->tenant;
        abort_unless($tenant, 403);

        return Receipt::with('issuer')->whereHas('invoice.lease', fn ($q) => $q->where('tenant_id', $tenant->id));
    }

    /** @param  list<Receipt>  $receipts */
    private function pdf(array $receipts, string $name): HttpResponse
    {
        return response(app(\App\Services\ReceiptPdf::class)->render($receipts), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }
}
