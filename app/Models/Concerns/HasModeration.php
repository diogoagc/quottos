<?php

namespace App\Models\Concerns;

use App\Enums\ModerationStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Moderation by an admin: the record's status, who decided it and when, and why it was rejected.
 *
 * New records start as pending. The `markAs…` methods don't save: persisting is the caller's job.
 */
trait HasModeration
{
    /**
     * Start new records as pending, and cast the status and the moderation date.
     */
    protected function initializeHasModeration(): void
    {
        $this->mergeCasts([
            'status' => ModerationStatus::class,
            'moderated_at' => 'datetime',
        ]);

        $this->attributes['status'] ??= ModerationStatus::Pending->value;
    }

    /**
     * Get the admin who approved or rejected the record.
     *
     * @return BelongsTo<User, $this>
     */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    /**
     * Determine whether the record is waiting for an admin to approve or reject it.
     */
    public function isPending(): bool
    {
        return $this->status === ModerationStatus::Pending;
    }

    /**
     * Determine whether an admin approved the record.
     */
    public function isApproved(): bool
    {
        return $this->status === ModerationStatus::Approved;
    }

    /**
     * Determine whether an admin rejected the record.
     */
    public function isRejected(): bool
    {
        return $this->status === ModerationStatus::Rejected;
    }

    /**
     * Approve the record as the given admin, now.
     */
    public function markAsApprovedBy(User $moderator): void
    {
        $this->forceFill([
            'status' => ModerationStatus::Approved,
            'moderated_by' => $moderator->getKey(),
            'moderated_at' => now(),
            'rejection_reason' => null,
        ]);
    }

    /**
     * Reject the record as the given admin, now. The reason is optional.
     */
    public function markAsRejectedBy(User $moderator, ?string $reason = null): void
    {
        $this->forceFill([
            'status' => ModerationStatus::Rejected,
            'moderated_by' => $moderator->getKey(),
            'moderated_at' => now(),
            'rejection_reason' => $reason,
        ]);
    }

    /**
     * Scope pending records.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where('status', ModerationStatus::Pending);
    }

    /**
     * Scope approved records.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->where('status', ModerationStatus::Approved);
    }

    /**
     * Scope rejected records.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function rejected(Builder $query): void
    {
        $query->where('status', ModerationStatus::Rejected);
    }
}
