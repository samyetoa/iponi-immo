<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $amount_due
 * @property int $amount_paid
 * @property Carbon $due_date
 * @property InvoiceStatus $status
 */
#[Fillable(['slug', 'invoice_number', 'lease_id', 'period_start', 'period_end', 'period_label', 'due_date', 'amount_due', 'amount_paid', 'status', 'notified_at', 'created_by', 'kind'])]
class Invoice extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'period_start' => 'date',
            'period_end' => 'date',
            'due_date' => 'date',
            'notified_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Lease, $this>
     */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The refundable caution deposit charged on this invoice (first invoice of a subscription), 0 when none. */
    public function cautionAmount(): int
    {
        return (int) $this->items->filter(fn (InvoiceItem $i) => str_starts_with((string) $i->description, 'Caution deposit'))->sum('amount');
    }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /**
     * @return HasMany<Receipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    /**
     * @return HasMany<Reminder, $this>
     */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    /** Amount still owed. */
    public function balance(): int
    {
        return max(0, $this->amount_due - $this->amount_paid);
    }

    /** Days past the due date while a balance remains (derived, never stored). */
    public function daysLate(): int
    {
        if ($this->balance() === 0 || ! $this->due_date->isPast()) {
            return 0;
        }

        return (int) $this->due_date->startOfDay()->diffInDays(now()->startOfDay());
    }
}
