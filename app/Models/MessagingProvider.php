<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An SMS or email provider: who sends, whether it is on, and how many messages a month it may send. */
#[Fillable(['channel', 'driver', 'sender', 'enabled', 'monthly_limit', 'api_key', 'is_default'])]
class MessagingProvider extends Model
{
    public const SMS = 'sms';

    public const EMAIL = 'email';

    protected $hidden = ['api_key'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'is_default' => 'boolean',
            'monthly_limit' => 'integer',
            'api_key' => 'encrypted',
        ];
    }

    /** The provider messages of this channel go through. */
    public static function default(string $channel): ?self
    {
        return static::where('channel', $channel)->orderByDesc('is_default')->orderBy('id')->first();
    }

    /** @return HasMany<MessageLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(MessageLog::class);
    }

    /** Messages sent since the start of the current month. */
    public function sentThisMonth(): int
    {
        return $this->logs()->where('status', MessageLog::SENT)->where('sent_at', '>=', now()->startOfMonth())->count();
    }

    /** True while the provider is on and under its monthly limit (0 = no limit). */
    public function canSend(): bool
    {
        return $this->enabled && ($this->monthly_limit === 0 || $this->sentThisMonth() < $this->monthly_limit);
    }
}
