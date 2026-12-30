<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['receipt_number', 'payment_id', 'invoice_id', 'invoice_number', 'shop_code', 'zone_name', 'tenant_business_name', 'tenant_contact_name', 'period_label', 'amount_paid', 'previous_balance', 'remaining_balance', 'payment_method', 'reference_id', 'payer_phone', 'paid_at', 'issued_by'])]
class Receipt extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'paid_at' => 'datetime',
        ];
    }

    /** The tenant's name as it was when the receipt was issued (see Tenant::displayName). */
    public function tenantName(): string
    {
        return $this->tenant_contact_name ?: $this->tenant_business_name;
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
