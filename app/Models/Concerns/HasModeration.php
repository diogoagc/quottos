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
 * - New records start as pending, at revision 1.
 * - An admin approves or rejects a pending record.
 * - Editing the record's content (any fillable attribute) makes it a new revision, and sends it back to pending:
 *   an approved record is no longer public, and a rejected one is resubmitted without its old rejection reason.
 *
 * The `markAs…` methods don't save: persisting is the caller's job. Every status the record takes is appended to
 * its moderation history by `ModerationObserver`.
 */
trait HasModeration
{
    /**
     * Send the record back to pending whenever its content is edited, and record its moderation history.
     * `observe()` builds a model instance, so it waits until the model has booted.
     */
    protected static function bootHasModeration(): void
    {
        static::updating(function (self $model): void {
            if ($model->isDirty($model->getFillable())) {
                $model->markAsEdited();
            }
        });

        static::whenBooted(fn () => static::observe(ModerationObserver::class));
    }

    /**
     * Start new records as pending at revision 1, and cast the status, the revision and the moderation date.
     */
    protected function initializeHasModeration(): void
    {
        $this->mergeCasts([
            'status' => ModerationStatus::class,
            'revision' => 'integer',
            'moderated_at' => 'datetime',
        ]);

        $this->attributes['status'] ??= ModerationStatus::Pending->value;
        $this->attributes['revision'] ??= 1;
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
     * Make the record a new revision waiting for moderation, and forget the previous decision.
     *
     * The new revision is always one more than the saved one, however often this runs before the record is saved.
     * Editing a fillable attribute calls it on save; call it directly for edits outside the record's own columns,
     * such as the categories of a quote.
     */
    public function markAsEdited(): void
    {
        $this->forceFill([
            'revision' => $this->getOriginal('revision') + 1,
            'status' => ModerationStatus::Pending,
            'moderated_by' => null,
            'moderated_at' => null,
            'rejection_reason' => null,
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
