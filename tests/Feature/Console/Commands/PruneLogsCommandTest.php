<?php

use App\Models\ApiRequestLog;
use App\Models\QuoteServe;

it('deletes the usage log rows and quote serves older than LOGS_RETENTION_DAYS', function () {
    $this->travelTo('2026-06-01 12:00:00');
    config(['logs.retention_days' => 30]);
    $oldRequest = ApiRequestLog::factory()->create(['created_at' => '2026-05-02 11:59:59']);
    $request = ApiRequestLog::factory()->create(['created_at' => '2026-05-02 12:00:00']);
    $oldServe = QuoteServe::factory()->create(['created_at' => '2026-05-02 11:59:59']);

    $this->artisan('app:prune-logs')
        ->expectsOutputToContain('Deleted 1 usage log row and 1 quote serve older than 30 days.')
        ->assertSuccessful();

    $this->assertModelMissing($oldRequest);
    $this->assertModelExists($request);
    $this->assertModelMissing($oldServe);
});

it('keeps the logs forever when LOGS_RETENTION_DAYS is null', function () {
    config(['logs.retention_days' => null]);
    $request = ApiRequestLog::factory()->create(['created_at' => '2000-01-01 00:00:00']);

    $this->artisan('app:prune-logs')
        ->expectsOutputToContain('The logs are kept forever (LOGS_RETENTION_DAYS is null), so nothing was deleted.')
        ->assertSuccessful();

    $this->assertModelExists($request);
});

it('fails without deleting anything when LOGS_RETENTION_DAYS is below 1 day', function () {
    config(['logs.retention_days' => 0]);
    $request = ApiRequestLog::factory()->create(['created_at' => '2000-01-01 00:00:00']);

    $this->artisan('app:prune-logs')
        ->expectsOutputToContain('LOGS_RETENTION_DAYS must be at least 1 day, or null to keep the logs forever.')
        ->assertFailed();

    $this->assertModelExists($request);
});
