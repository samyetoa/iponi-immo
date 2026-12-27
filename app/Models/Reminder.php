<?php

namespace App\Models;

use App\Enums\ReminderChannel;
use App\Enums\ReminderLevel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['invoice_id', 'invoice_number', 'shop_code', 'tenant_name', 'channel', 'level', 'message', 'amount', 'sent_at', 'sent_by'])]
class Reminder extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'channel' => ReminderChannel::class,
            'level' => ReminderLevel::class,
            'sent_at' => 'date',
        ];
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
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
