<?php

namespace App\Models;

use App\Enums\OpStatus;
use App\Enums\OpType;
use App\Enums\Priority;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property OpStatus $status
 * @property Carbon|null $scheduled_for
 */
#[Fillable(['shop_id', 'type', 'title', 'notes', 'priority', 'status', 'vendor', 'scheduled_for', 'cost', 'created_by', 'completed_at'])]
class WorkOrder extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => OpType::class,
            'priority' => Priority::class,
            'status' => OpStatus::class,
            'scheduled_for' => 'date',
            'completed_at' => 'date',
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<WorkOrderChecklistItem, $this>
     */
    public function checklistItems(): HasMany
    {
        return $this->hasMany(WorkOrderChecklistItem::class);
    }

    /** Late = not done and scheduled before today. */
    public function isLate(): bool
    {
        return $this->status !== OpStatus::Done && $this->scheduled_for !== null && $this->scheduled_for->isBefore(today());
    }
}
