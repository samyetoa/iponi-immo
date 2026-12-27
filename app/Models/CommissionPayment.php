<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One instalment paid towards a month's management commission (a month can be settled in several).
 */
#[Fillable(['month', 'batch', 'reference', 'amount', 'due', 'rent_total', 'paid_at', 'paid_by'])]
class CommissionPayment extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['paid_at' => 'date'];
    }

    public function payer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
