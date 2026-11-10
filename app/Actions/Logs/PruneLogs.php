<?php

namespace App\Actions\Logs;

use App\Models\ApiRequestLog;
use App\Models\QuoteServe;
use Carbon\CarbonInterface;

/**
 * Delete the rows of the logs that grow with traffic, the usage log and the quote serves, created before a date.
 *
 * The rows go a chunk at a time, so a large backlog never holds the database's write lock for long: the API's own
 * writes run between the chunks. The audit log and the moderation history are append-only, and never pruned.
 */
final class PruneLogs
{
    /**
     * @param  int  $chunkSize  the most rows one delete statement removes
     */
    public function __construct(
        private readonly int $chunkSize = 1000,
    ) {}

    /**
     * @return array{api_request_logs: int, quote_serves: int} the number of rows deleted from each table
     */
    public function handle(CarbonInterface $createdBefore): array
    {
        return [
            'api_request_logs' => $this->deleteCreatedBefore(ApiRequestLog::class, $createdBefore),
            'quote_serves' => $this->deleteCreatedBefore(QuoteServe::class, $createdBefore),
        ];
    }

    /**
     * @param  class-string<ApiRequestLog|QuoteServe>  $model
     */
    private function deleteCreatedBefore(string $model, CarbonInterface $createdBefore): int
    {
        $deleted = 0;

        do {
            $deletedInChunk = (int) $model::query()
                ->where('created_at', '<', $createdBefore)
                ->limit($this->chunkSize)
                ->delete();

            $deleted += $deletedInChunk;
        } while ($deletedInChunk === $this->chunkSize);

        return $deleted;
    }
}
