<?php

namespace App\Console\Commands;

use App\Actions\Logs\PruneLogs;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('app:prune-logs')]
#[Description('Delete the usage log rows and quote serves older than LOGS_RETENTION_DAYS')]
class PruneLogsCommand extends Command
{
    /**
     * Execute the console command.
     *
     * The scheduler runs it every day. With `LOGS_RETENTION_DAYS=null`, the logs are kept forever and nothing is deleted.
     */
    public function handle(PruneLogs $pruneLogs): int
    {
        $retentionDays = config('logs.retention_days');

        if ($retentionDays === null) {
            $this->components->info('The logs are kept forever (LOGS_RETENTION_DAYS is null), so nothing was deleted.');

            return self::SUCCESS;
        }

        if (! is_int($retentionDays) || $retentionDays < 1) {
            $this->components->error('LOGS_RETENTION_DAYS must be at least 1 day, or null to keep the logs forever.');

            return self::FAILURE;
        }

        $deleted = $pruneLogs->handle(now()->subDays($retentionDays));

        $this->components->info(sprintf(
            'Deleted %d %s and %d %s older than %d days.',
            $deleted['api_request_logs'],
            Str::plural('usage log row', $deleted['api_request_logs']),
            $deleted['quote_serves'],
            Str::plural('quote serve', $deleted['quote_serves']),
            $retentionDays,
        ));

        return self::SUCCESS;
    }
}
