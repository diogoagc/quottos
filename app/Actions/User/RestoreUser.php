<?php

namespace App\Actions\User;

use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Restore a deleted account with the content that was deleted with it.
 *
 * Only content whose `deleted_at` is the account's comes back: quotes, authors and categories the user deleted
 * themselves were deleted permanently and are gone. The content is restored in bulk, without model events or a new
 * `updated_at`, as it was deleted.
 */
final class RestoreUser
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $deletedAt = $user->deleted_at;

            $user->restore();

            $ownedContent = [
                Quote::query()->ownedBy($user),
                Author::query()->ownedBy($user),
                Category::query()->ownedBy($user),
            ];

            Model::withoutTimestamps(function () use ($ownedContent, $deletedAt): void {
                foreach ($ownedContent as $content) {
                    $content->onlyTrashed()->where('deleted_at', $deletedAt)->restore();
                }
            });
        });
    }
}
