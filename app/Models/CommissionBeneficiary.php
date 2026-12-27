<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An administrator who receives a share of the management commission over a period.
 *
 * @property int $id
 * @property int $user_id
 * @property string $rate
 * @property \Illuminate\Support\Carbon $starts_on
 * @property \Illuminate\Support\Carbon|null $ends_on
 */
#[Fillable(['user_id', 'rate', 'starts_on', 'ends_on'])]
class CommissionBeneficiary extends Model
{
    protected function casts(): array
    {
        return ['rate' => 'decimal:2', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
