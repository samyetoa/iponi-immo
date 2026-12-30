<?php

namespace App\Http\Controllers\Manager;

use App\Enums\ShopStatus;
use App\Http\Controllers\Controller;
use App\Models\CollectorStint;
use App\Models\CommissionBeneficiary;
use App\Models\CommissionPayment;
use App\Models\Invoice;
use App\Models\Issue;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Reminder;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\Zone;
use App\Services\ActivityLogService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Delete one or several rows of a manager list (administrators only).
 *
 * A row is deleted only when nothing depends on it, so money history and reports stay correct:
 * an invoice with a payment, a tenant with a subscription or a shop that was rented is refused with the reason.
 * Payments, receipts and the activity log are never deleted.
 */
class DeleteController extends Controller
{
    public const TYPES = ['zone', 'shop', 'tenant', 'lease', 'invoice', 'workOrder', 'issue', 'reminder', 'user'];

    public function __invoke(Request $request, ActivityLogService $activity): RedirectResponse
    {
        abort_unless($request->user()->isAdministrator(), 403);

        $data = $request->validate([
            'type' => ['required', Rule::in(self::TYPES)],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required', 'string', 'max:100'],
        ]);

        $deleted = 0;
        $refused = [];
        foreach (array_unique($data['ids']) as $ref) {
            $record = $this->find($data['type'], $ref);
            if (! $record) {
                $refused[$ref] = __('Not found. It may already be deleted.');

                continue;
            }

            $reason = $this->blocker($data['type'], $record, $request->user());
            if ($reason !== null) {
                $refused[$this->label($data['type'], $record)] = $reason;

                continue;
            }

            $label = $this->label($data['type'], $record);
            DB::transaction(fn () => $this->delete($data['type'], $record));
            $activity->record("{$data['type']}.deleted", "Deleted {$data['type']} {$label}", null, ['ref' => $ref, 'label' => $label]);
            $deleted++;
        }

        // The screen shows how many went and why the others stayed.
        Inertia::flash('deletion', [
            'deleted' => $deleted,
            'refused' => collect($refused)->map(fn ($reason, $label) => ['label' => (string) $label, 'reason' => $reason])->values()->all(),
        ]);

        return back();
    }

    /** Find a row by the id the list shows (a slug, "inv-14", "shop-a002"...). */
    private function find(string $type, string $ref): ?Model
    {
        $number = fn (string $prefix) => str_starts_with($ref, $prefix) && ctype_digit(substr($ref, strlen($prefix)))
            ? (int) substr($ref, strlen($prefix)) : null;
        $code = fn (string $prefix) => str_starts_with($ref, $prefix) ? substr($ref, strlen($prefix)) : null;
        $shopByKey = fn (?string $key) => $key === null ? null
            : Shop::query()->whereRaw("lower(replace(code, '-', '')) = ?", [$key])->first();

        return match ($type) {
            'zone' => Zone::where('slug', $ref)->first(),
            'shop' => $shopByKey($code('shop-')),
            'tenant' => Tenant::where('slug', $ref)->first() ?? (ctype_digit($ref) ? Tenant::find((int) $ref) : null),
            'lease' => $shopByKey($code('lease-'))?->currentLease()->first(),
            'invoice' => Invoice::where('slug', $ref)->first() ?? (($n = $number('inv-')) ? Invoice::find($n) : null),
            'workOrder' => ($n = $number('wo-')) ? WorkOrder::find($n) : null,
            'issue' => ($n = $number('iss-')) ? Issue::find($n) : null,
            'reminder' => ($n = $number('rem-')) ? Reminder::find($n) : null,
            // The hidden super admin cannot be deleted from the app.
            'user' => ctype_digit($ref) ? User::listed()->find((int) $ref) : null,
        };
    }

    /** Why this row cannot be deleted, or null when it can. */
    private function blocker(string $type, Model $record, User $me): ?string
    {
        return match ($type) {
            'zone' => $record->shops()->exists() ? __('This zone still has shops. Move or delete them first.') : null,
            'shop' => match (true) {
                $record->leases()->exists() => __('This shop has been rented: its subscriptions and invoices are kept.'),
                $record->issues()->exists() || $record->workOrders()->exists() => __('This shop has issues or work orders. Delete them first.'),
                default => null,
            },
            // A tenant entered by mistake (an old tenant from the import, say) goes with their subscriptions,
            // as long as no money was ever received from them.
            'tenant' => match (true) {
                $record->payments()->exists() => __('This tenant has made payments.'),
                $record->leases()->get()->contains(fn (Lease $l) => $this->leaseHasMoney($l)) => __('Money has been received on this subscription. End it instead.'),
                default => null,
            },
            'lease' => $this->leaseHasMoney($record) ? __('Money has been received on this subscription. End it instead.') : null,
            'invoice' => $record->amount_paid > 0 || $record->receipts()->exists()
                ? __('This invoice has been paid, fully or in part.') : null,
            'user' => $this->userBlocker($record, $me),
            default => null,
        };
    }

    private function leaseHasMoney(Lease $lease): bool
    {
        $invoices = $lease->invoices()->select('id');

        return $lease->invoices()->where('amount_paid', '>', 0)->exists()
            || Receipt::whereIn('invoice_id', $invoices)->exists();
    }

    private function userBlocker(User $user, User $me): ?string
    {
        return match (true) {
            $user->is($me) => __('You cannot delete your own account.'),
            // A tenant's account follows the tenant's rules.
            $user->tenant !== null => $this->blocker('tenant', $user->tenant, $me),
            Payment::where('recorded_by', $user->id)->exists()
                || Receipt::where('issued_by', $user->id)->exists() => __('This user has recorded payments.'),
            CollectorStint::where('user_id', $user->id)->exists() => __('This user has a collector history. Deactivate the account instead.'),
            CommissionBeneficiary::where('user_id', $user->id)->exists()
                || CommissionPayment::where('paid_by', $user->id)->exists() => __('This user has commission records. Deactivate the account instead.'),
            $user->managedZones()->exists() => __('This user manages a zone. Choose another manager for it first.'),
            default => null,
        };
    }

    private function delete(string $type, Model $record): void
    {
        match ($type) {
            'tenant' => $this->deleteTenant($record),
            'lease' => $this->deleteLease($record),
            'user' => $record->tenant ? $this->deleteTenant($record->tenant) : $record->delete(),
            default => $record->delete(),
        };
    }

    /** Their subscriptions (no money received on them) and sign-in account go with it. */
    private function deleteTenant(Tenant $tenant): void
    {
        $tenant->leases()->each(fn (Lease $lease) => $this->deleteLease($lease));
        $user = $tenant->user;
        $tenant->delete();
        $user?->delete();
    }

    /** A subscription with no money received: remove its unpaid invoices and free the shop. */
    private function deleteLease(Lease $lease): void
    {
        $shop = $lease->shop;
        $lease->invoices()->each(fn (Invoice $invoice) => $invoice->delete());
        $lease->delete();
        if ($shop && ! $shop->currentLease()->exists()) {
            $shop->update(['status' => ShopStatus::Available]);
        }
    }

    private function label(string $type, Model $record): string
    {
        return match ($type) {
            'zone' => $record->name,
            'shop' => $record->code,
            'tenant' => $record->displayName(),
            'lease' => $record->shop?->code ?? (string) $record->id,
            'invoice' => $record->invoice_number,
            'workOrder' => $record->title ?? "#{$record->id}",
            'issue' => $record->title ?? "#{$record->id}",
            'reminder' => "#{$record->id}",
            'user' => $record->name,
        };
    }
}
