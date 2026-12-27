<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One SMS or email handed to a provider, kept to count usage against the monthly limit. */
#[Fillable(['messaging_provider_id', 'channel', 'driver', 'recipient', 'subject', 'status', 'error', 'sent_at'])]
class MessageLog extends Model
{
    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const BLOCKED = 'blocked';

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /** @return BelongsTo<MessagingProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(MessagingProvider::class, 'messaging_provider_id');
    }
}
