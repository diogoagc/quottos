<?php

namespace App\Observers;

use App\Enums\ModerationStatus;
use App\Models\AuditLog;
use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use Illuminate\Support\Str;

/**
 * Audits what happens to quotes, authors and categories: `{type}.created`, `.edited`, `.approved`, `.rejected`,
 * `.moderation_reset` (an edit sent approved or rejected content back to pending) and `.deleted`.
 *
 * Only the names of the changed attributes are kept, never their values. Deleting an account soft deletes its content
 * in bulk, without model events: that is audited once, as `user.deleted`.
 */
final class ContentAuditObserver
{
    /**
     * Audit the creation.
     */
    public function created(Quote|Author|Category $subject): void
    {
        AuditLog::record($this->event($subject, 'created'), $subject);
    }

    /**
     * Audit an edit of the content, then its moderation: a decision, or the reset to pending that the edit caused.
     */
    public function updated(Quote|Author|Category $subject): void
    {
        if ($subject->wasChanged('revision')) {
            AuditLog::record($this->event($subject, 'edited'), $subject, [
                'revision' => $subject->revision,
                'changed' => array_values(array_intersect(array_keys($subject->getChanges()), $subject->getFillable())),
            ]);
        }

        if (! $subject->wasChanged('status')) {
            return;
        }

        match ($subject->status) {
            ModerationStatus::Approved => AuditLog::record($this->event($subject, 'approved'), $subject, [
                'revision' => $subject->revision,
            ]),
            ModerationStatus::Rejected => AuditLog::record($this->event($subject, 'rejected'), $subject, [
                'revision' => $subject->revision,
                'rejection_reason' => $subject->rejection_reason,
            ]),
            ModerationStatus::Pending => AuditLog::record($this->event($subject, 'moderation_reset'), $subject, [
                'from' => $subject->getRawOriginal('status'),
                'revision' => $subject->revision,
            ]),
        };
    }

    /**
     * Audit an explicit, permanent deletion.
     */
    public function forceDeleted(Quote|Author|Category $subject): void
    {
        AuditLog::record($this->event($subject, 'deleted'), $subject);
    }

    /**
     * The event name, e.g. `quote.created`.
     */
    private function event(Quote|Author|Category $subject, string $action): string
    {
        return Str::snake(class_basename($subject)).'.'.$action;
    }
}
