<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['slug', 'user_id', 'business_name', 'contact_name', 'category', 'language', 'joined_date', 'avatar_initials', 'accent_color', 'sign_in_sent_at'])]
class Tenant extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'joined_date' => 'date',
            'sign_in_sent_at' => 'datetime',
        ];
    }

    /** The name shown everywhere: the tenant's own name. The company is optional and only used when no name was entered. */
    public function displayName(): string
    {
        return $this->contact_name ?: $this->business_name;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Lease, $this>
     */
    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasManyThrough<Invoice, Lease, $this>
     */
    public function invoices(): HasManyThrough
    {
        return $this->hasManyThrough(Invoice::class, Lease::class);
    }

    /** Whether "joined" is only the stand-in start date of a subscription from before the app. */
    public function joinedUnknown(): bool
    {
        return $this->joined_date !== null
            && $this->leases->contains(fn (Lease $l) => $l->startUnknown() && $l->start_date->isSameDay($this->joined_date));
    }
}
