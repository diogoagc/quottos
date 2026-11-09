<?php

namespace App\Observers;

use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use Illuminate\Support\Facades\Auth;

/**
 * Records the moderation history of every model that uses `HasModeration`.
 *
 * A transition is recorded when a record is created and whenever its status changes, in the same transaction as
 * the change. Approvals and rejections are credited to the moderator; other changes to the logged-in user, if any.
 */
final class ModerationObserver
{
    /**
     * Record the record's first status.
     */
    public function created(Quote|Author|Category $subject): void
    {
        $this->record($subject, null);
    }

    /**
     * Record the change when the status changed.
     */
    public function updated(Quote|Author|Category $subject): void
    {
        if ($subject->wasChanged('status')) {
            $this->record($subject, $subject->getRawOriginal('status'));
        }
    }

    /**
     * Append a transition from the given status to the record's current one.
     */
    private function record(Quote|Author|Category $subject, ?string $fromStatus): void
    {
        $subject->moderationTransitions()->create([
            'actor_id' => $subject->isPending() ? Auth::id() : $subject->moderated_by,
            'from_status' => $fromStatus,
            'to_status' => $subject->status,
            'rejection_reason' => $subject->isRejected() ? $subject->rejection_reason : null,
        ]);
    }
}
