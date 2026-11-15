<?php

namespace App\Actions\User;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

/**
 * Delete for good the accounts created before a date that never verified their email address, with their access
 * tokens and password reset tokens, so their email can be registered again.
 *
 * - An account created on or after the date is kept, however the action is called: it still has time to verify.
 * - Admins are kept, so the cleanup can never remove the last one.
 * - Accounts that were deleted (soft deleted) are kept: their email stays taken on purpose.
 *
 * An email never changes and only a verified account can create content, so these accounts own nothing. They go a
 * chunk at a time, in bulk and without model events, so a large backlog never holds the database's write lock for
 * long and the audit log gets no entry for an account that was never used.
 */
final class PruneUnverifiedUsers
{
    /**
     * @param  int  $chunkSize  the most accounts one transaction deletes
     */
    public function __construct(
        private readonly int $chunkSize = 1000,
    ) {}

    /**
     * @return int the number of accounts deleted
     */
    public function handle(CarbonInterface $createdBefore): int
    {
        /** @var class-string<PersonalAccessToken> $tokenModel */
        $tokenModel = Sanctum::personalAccessTokenModel();
        $passwordResetTokensTable = (string) config('auth.passwords.'.config('auth.defaults.passwords').'.table');

        $deleted = 0;

        do {
            $emailsById = User::query()
                ->whereNull('email_verified_at')
                ->where('is_admin', false)
                ->where('created_at', '<', $createdBefore)
                ->limit($this->chunkSize)
                ->pluck('email', 'id');

            if ($emailsById->isEmpty()) {
                break;
            }

            DB::transaction(function () use ($emailsById, $tokenModel, $passwordResetTokensTable): void {
                $tokenModel::query()
                    ->where('tokenable_type', (new User)->getMorphClass())
                    ->whereIn('tokenable_id', $emailsById->keys())
                    ->delete();

                DB::table($passwordResetTokensTable)->whereIn('email', $emailsById->values())->delete();

                User::query()->whereKey($emailsById->keys())->forceDelete();
            });

            $deleted += $emailsById->count();
        } while ($emailsById->count() === $this->chunkSize);

        return $deleted;
    }
}
