<?php

namespace App\Actions\Auth;

use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

/**
 * Delete the access tokens that Sanctum no longer accepts: the ones whose own `expires_at` has passed and, when
 * `sanctum.expiration` is set, the ones older than it.
 *
 * Quottos issues tokens that never expire, so a token is only deleted here if it was given an expiry. A token without
 * one is kept, however old or unused: it only stops working when its user logs out, changes or resets their password,
 * or deletes their account.
 */
final class PruneExpiredAccessTokens
{
    /**
     * @return int the number of tokens deleted
     */
    public function handle(): int
    {
        $expirationMinutes = (int) config('sanctum.expiration');

        /** @var class-string<PersonalAccessToken> $tokenModel */
        $tokenModel = Sanctum::personalAccessTokenModel();

        return (int) $tokenModel::query()
            ->where(fn (Builder $query): Builder => $query
                ->where('expires_at', '<', now())
                ->when($expirationMinutes > 0, fn (Builder $query): Builder => $query
                    ->orWhere('created_at', '<=', now()->subMinutes($expirationMinutes))))
            ->delete();
    }
}
