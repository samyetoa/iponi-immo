<?php

namespace App\Models;

use App\Enums\IssueCategory;
use App\Enums\IssueStatus;
use App\Enums\Severity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['shop_id', 'title', 'detail', 'category', 'severity', 'status', 'reported_by', 'assigned_to', 'resolved_at', 'photos'])]
class Issue extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'category' => IssueCategory::class,
            'severity' => Severity::class,
            'status' => IssueStatus::class,
            'resolved_at' => 'date',
            'photos' => 'array',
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
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Who a new issue is assigned to: the administrator who opens it, else (a tenant's report) the first active one.
     * Never the hidden super admin, who is not shown to anyone.
     */
    public static function defaultAssignee(User $reporter): ?int
    {
        return $reporter->isAdministrator() && ! $reporter->is_super_admin
            ? $reporter->id
            : User::listed()->where('active', true)->whereHas('role', fn ($q) => $q->where('name', 'Administrator'))->orderBy('id')->value('id');
    }

    /**
     * @return HasMany<IssueComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(IssueComment::class);
    }
}
