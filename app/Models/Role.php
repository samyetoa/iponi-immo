<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $name
 */
#[Fillable(['name', 'description', 'color'])]
class Role extends Model
{
    /**
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role');
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Whether administrators may turn this permission on or off for the role. Administrators always have
     * everything, tenants never have any, and zone managers cannot open the users page (EnsurePortalAccess).
     */
    public function canChangePermission(string $permission): bool
    {
        return ! in_array($this->name, ['Administrator', 'Tenant'], true)
            && ! ($this->name === 'Property Manager' && $permission === 'Manage users');
    }

    public function hasPermission(string $permission): bool
    {
        return $this->permissions->contains('name', $permission);
    }
}
