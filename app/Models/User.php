<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property int|null $role_id
 * @property string|null $title
 * @property string|null $admin_type
 * @property bool $collects_commission
 * @property bool $sms_alerts
 * @property bool $active
 * @property bool $must_change_password
 * @property bool $is_super_admin
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'phone', 'password', 'role_id', 'admin_type', 'collects_commission', 'title', 'active', 'sms_alerts', 'must_change_password', 'last_seen_at'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'sms_alerts' => 'boolean',
            'must_change_password' => 'boolean',
            'is_super_admin' => 'boolean',
            'collects_commission' => 'boolean',
            'last_seen_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** People sign in by phone, so an email is optional. The column is required: without one, a placeholder at this domain is stored. */
    public const NO_EMAIL_DOMAIN = '@boutikflow.invalid';

    public static function placeholderEmail(): string
    {
        return 'user-'.Str::lower(Str::random(16)).self::NO_EMAIL_DOMAIN;
    }

    /** False when the email is only a placeholder: never show it or write to it. */
    public function hasRealEmail(): bool
    {
        return filled($this->email) && ! str_ends_with($this->email, self::NO_EMAIL_DOMAIN);
    }

    /**
     * Leave out the hidden super admin (it is never listed, picked or shown to other staff).
     *
     * @param  Builder<User>  $query
     */
    public function scopeListed(Builder $query): void
    {
        $query->where('is_super_admin', false);
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** The tenant record of this account (only for users with the Tenant role). */
    /**
     * @return HasOne<Tenant, $this>
     */
    public function tenant(): HasOne
    {
        return $this->hasOne(Tenant::class);
    }

    /** Zones this staff user can work in (administrators see every zone and need no rows). */
    /**
     * @return BelongsToMany<Zone, $this>
     */
    public function zones(): BelongsToMany
    {
        return $this->belongsToMany(Zone::class, 'zone_user');
    }

    /** Zones where this user is the rent collector. */
    /**
     * @return HasMany<Zone, $this>
     */
    public function managedZones(): HasMany
    {
        return $this->hasMany(Zone::class, 'manager_id');
    }

    public function isAdministrator(): bool
    {
        return $this->role?->name === 'Administrator';
    }

    /** Has the Tenant role, or owns a tenant record: a missing or wrong role never turns a tenant into staff. */
    public function isTenant(): bool
    {
        return $this->role?->name === 'Tenant' || $this->tenant !== null;
    }

    /** Runs the zones they are the rent collector of, and nothing else (see EnsurePortalAccess for their screens). */
    public function isZoneManager(): bool
    {
        return $this->role?->name === 'Property Manager';
    }

    /**
     * Staff who may only look (the Viewer role, or no role at all): nothing beyond "View reports".
     * They may not create or change records such as issues and work orders.
     */
    public function isReadOnly(): bool
    {
        if ($this->isAdministrator()) {
            return false;
        }

        return ! $this->role || $this->role->permissions->pluck('name')->diff(['View reports'])->isEmpty();
    }

    public function hasPermission(string $permission): bool
    {
        return $this->isAdministrator() || (bool) $this->role?->hasPermission($permission);
    }

    /**
     * The zones this user may work in: all of them for administrators, the ones they currently manage for
     * zone managers, and the ones they are attached to for other staff.
     *
     * @return Builder<Zone>
     */
    public function accessibleZones(): Builder
    {
        return match (true) {
            $this->isAdministrator() => Zone::query(),
            $this->isZoneManager() => Zone::query()->where('manager_id', $this->id),
            default => Zone::query()->whereIn('id', $this->zones()->select('zones.id')),
        };
    }

    /** Whether this user may work in the given zone. */
    public function canAccessZone(int $zoneId): bool
    {
        return $this->accessibleZones()->whereKey($zoneId)->exists();
    }
}
