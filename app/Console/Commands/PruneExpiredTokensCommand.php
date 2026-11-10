<?php

namespace App\Console\Commands;

use App\Actions\Auth\PruneExpiredAccessTokens;
use App\Actions\Auth\PruneExpiredPasswordResetTokens;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('app:prune-expired-tokens')]
#[Description('Delete the expired access tokens and password reset tokens')]
class PruneExpiredTokensCommand extends Command
{
    /**
     * Execute the console command.
     *
     * The scheduler runs it every day. Access tokens never expire unless one was given an expiry, so the tokens in use
     * are always kept.
     */
    public function handle(
        PruneExpiredAccessTokens $pruneExpiredAccessTokens,
        PruneExpiredPasswordResetTokens $pruneExpiredPasswordResetTokens,
    ): int {
        $deletedAccessTokens = $pruneExpiredAccessTokens->handle();

        $pruneExpiredPasswordResetTokens->handle();

        $this->components->info(sprintf(
            'Deleted %d expired %s and the expired password reset tokens.',
            $deletedAccessTokens,
            Str::plural('access token', $deletedAccessTokens),
        ));

        return self::SUCCESS;
    }
}
