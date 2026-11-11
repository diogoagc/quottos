<?php

namespace App\Actions\Quote;

use App\Dtos\Moderation\UpdateModerationDto;
use App\Enums\ModerationStatus;
use App\Exceptions\ModerationConflictException;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Approve or reject the quote as the given admin.
 *
 * The decision is about the revision the admin reviewed, and only a pending quote can get one. The row is read again
 * and locked first, so an edit saved in between makes the decision stale instead of approving content the admin never saw.
 */
final class ModerateQuote
{
    /**
     * @throws ModerationConflictException
     */
    public function handle(Quote $quote, User $moderator, UpdateModerationDto $payload): Quote
    {
        return DB::transaction(function () use ($quote, $moderator, $payload): Quote {
            $quote = Quote::query()->whereKey($quote->getKey())->lockForUpdate()->firstOrFail();

            if ($quote->revision !== $payload->revision) {
                throw ModerationConflictException::staleRevision($quote, $payload->revision);
            }

            if (! $quote->isPending()) {
                throw ModerationConflictException::notPending($quote);
            }

            if ($payload->status === ModerationStatus::Approved) {
                $quote->markAsApprovedBy($moderator);
            } else {
                $quote->markAsRejectedBy($moderator, $payload->rejectionReason);
            }

            $quote->save();

            return $quote;
        });
    }
}
