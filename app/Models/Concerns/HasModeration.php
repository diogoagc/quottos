<?php

namespace App\Models\Concerns;

use App\Enums\ModerationStatus;
use App\Models\ModerationTransition;
use App\Models\User;
use App\Observers\ModerationObserver;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Moderation by an admin: the record's status, who decided it and when, and why it was rejected.
 *
 * New records start as pending. The `markAs…` methods don't save: persisting is the caller's job. Every status
 * the record takes is appended to its moderation history by `ModerationObserver`.
 */
trait HasModeration
{
    /**
     * Record the moderation history of the model. `observe()` builds a model instance, so it waits until the
     * model has booted.
     */
    protected static function bootHasModeration(): void
    {
        static::whenBooted(fn () => static::observe(ModerationObserver::class));
    }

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
     * Get every status change of the record, from its creation on.
     *
     * @return MorphMany<ModerationTransition, $this>
     */
    public function moderationTransitions(): MorphMany
    {
        return $this->morphMany(ModerationTransition::class, 'subject');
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
