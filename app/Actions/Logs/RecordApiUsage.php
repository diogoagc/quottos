<?php

namespace App\Actions\Logs;

use App\Models\ApiRequestLog;

/**
 * Write one row of the usage log (see `ApiRequestLog`).
 */
final class RecordApiUsage
{
    /**
     * @param  array{
     *     user_id: string|null,
     *     method: string,
     *     route_name: string|null,
     *     route_pattern: string|null,
     *     status_code: int,
     *     duration_ms: int,
     * }  $attributes
     */
    public function handle(array $attributes): ApiRequestLog
    {
        return ApiRequestLog::query()->create($attributes);
    }
}
