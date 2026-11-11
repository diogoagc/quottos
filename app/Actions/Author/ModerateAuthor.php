<?php

namespace App\Actions\Author;

use App\Dtos\Moderation\UpdateModerationDto;
use App\Enums\ModerationStatus;
use App\Exceptions\ModerationConflictException;
use App\Models\Author;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Approve or reject the author as the given admin.
 *
 * The decision is about the revision the admin reviewed, and only a pending author can get one. The row is read again
 * and locked first, so an edit saved in between makes the decision stale instead of approving a name the admin never saw.
 */
final class ModerateAuthor
{
    /**
     * @throws ModerationConflictException
     */
    public function handle(Author $author, User $moderator, UpdateModerationDto $payload): Author
    {
        return DB::transaction(function () use ($author, $moderator, $payload): Author {
            $author = Author::query()->whereKey($author->getKey())->lockForUpdate()->firstOrFail();

            if ($author->revision !== $payload->revision) {
                throw ModerationConflictException::staleRevision($author, $payload->revision);
            }

            if (! $author->isPending()) {
                throw ModerationConflictException::notPending($author);
            }

            if ($payload->status === ModerationStatus::Approved) {
                $author->markAsApprovedBy($moderator);
            } else {
                $author->markAsRejectedBy($moderator, $payload->rejectionReason);
            }

            $author->save();

            return $author;
        });
    }
}
