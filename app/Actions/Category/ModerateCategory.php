<?php

namespace App\Actions\Category;

use App\Dtos\Moderation\UpdateModerationDto;
use App\Enums\ModerationStatus;
use App\Exceptions\ModerationConflictException;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Approve or reject the category as the given admin.
 *
 * The decision is about the revision the admin reviewed, and only a pending category can get one. The row is read again
 * and locked first, so an edit saved in between makes the decision stale instead of approving a name the admin never saw.
 */
final class ModerateCategory
{
    /**
     * @throws ModerationConflictException
     */
    public function handle(Category $category, User $moderator, UpdateModerationDto $payload): Category
    {
        return DB::transaction(function () use ($category, $moderator, $payload): Category {
            $category = Category::query()->whereKey($category->getKey())->lockForUpdate()->firstOrFail();

            if ($category->revision !== $payload->revision) {
                throw ModerationConflictException::staleRevision($category, $payload->revision);
            }

            if (! $category->isPending()) {
                throw ModerationConflictException::notPending($category);
            }

            if ($payload->status === ModerationStatus::Approved) {
                $category->markAsApprovedBy($moderator);
            } else {
                $category->markAsRejectedBy($moderator, $payload->rejectionReason);
            }

            $category->save();

            return $category;
        });
    }
}
