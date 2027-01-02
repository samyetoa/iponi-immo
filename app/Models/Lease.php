<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\LeaseStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $monthly_rent
 * @property BillingCycle $billing_cycle
 * @property LeaseStatus $status
 * @property Carbon $start_date
 * @property Carbon $end_date
 */
#[Fillable(['shop_id', 'tenant_id', 'activity', 'monthly_rent', 'billing_cycle', 'start_date', 'end_date', 'security_deposit', 'deposit_condition', 'deposit_deducted', 'deposit_refunded', 'deposit_note', 'deposit_settled_at', 'status', 'ended_at', 'billed_until'])]
class Lease extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'billing_cycle' => BillingCycle::class,
            'status' => LeaseStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'ended_at' => 'date',
            'billed_until' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Shop, $this>
     */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * The end of lease as typed in. Subscriptions entered before this was kept apart had their end date set
     * two years after "billed until": for those, "billed until" is what was typed.
     */
    public function recordedEnd(): CarbonInterface
    {
        return $this->billed_until && $this->end_date->isSameDay($this->billed_until->copy()->addYears(2))
            ? $this->billed_until : $this->end_date;
    }

    /**
     * A tenant from before the app whose move-in date nobody typed: the start date is only a stand-in
     * (the month of entry, or of the end of lease if earlier) and must not be shown as a fact.
     */
    public function startUnknown(): bool
    {
        return $this->billed_until !== null && $this->created_at !== null
            && $this->start_date->isSameDay($this->created_at->copy()->startOfMonth()->min($this->recordedEnd()->copy()->startOfMonth()));
    }

    /** The start date to show to people. */
    public function startLabel(string $format = 'd/m/Y'): string
    {
        return $this->startUnknown() ? __('Before Iponi Immo') : $this->start_date->format($format);
    }

    /** Amount billed per invoice: monthly rent times the months of the billing cycle. */
    public function cycleAmount(): int
    {
        return $this->monthly_rent * $this->billing_cycle->months();
    }

    /** Derived status: active and ending within the given number of days. */
    public function isExpiringSoon(int $days = 90): bool
    {
        return $this->status === LeaseStatus::Active
            && $this->end_date->between(now()->startOfDay(), now()->addDays($days)->endOfDay());
    }

    /** @param  Builder<Lease>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', LeaseStatus::Active->value);
    }
}
