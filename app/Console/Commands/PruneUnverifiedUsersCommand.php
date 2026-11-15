<?php

namespace App\Console\Commands;

use App\Actions\User\PruneUnverifiedUsers;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('app:prune-unverified-users')]
#[Description('Delete the accounts that never verified their email and are older than UNVERIFIED_ACCOUNTS_RETENTION_DAYS')]
class PruneUnverifiedUsersCommand extends Command
{
    /**
     * Execute the console command.
     *
     * The scheduler runs it every day. Run by hand, it applies the same number of days, so an account that was just
     * created is never deleted. With `UNVERIFIED_ACCOUNTS_RETENTION_DAYS=null`, nothing is deleted.
     */
    public function handle(PruneUnverifiedUsers $pruneUnverifiedUsers): int
    {
        $retentionDays = config('accounts.unverified_retention_days');

        if ($retentionDays === null) {
            $this->components->info('Unverified accounts are kept forever (UNVERIFIED_ACCOUNTS_RETENTION_DAYS is null), so nothing was deleted.');

            return self::SUCCESS;
        }

        if (! is_int($retentionDays) || $retentionDays < 1) {
            $this->components->error('UNVERIFIED_ACCOUNTS_RETENTION_DAYS must be at least 1 day, or null to keep unverified accounts forever.');

            return self::FAILURE;
        }

        $deleted = $pruneUnverifiedUsers->handle(now()->subDays($retentionDays));

        $this->components->info(sprintf(
            'Deleted %d unverified %s older than %d days.',
            $deleted,
            Str::plural('account', $deleted),
            $retentionDays,
        ));

        return self::SUCCESS;
    }
}
