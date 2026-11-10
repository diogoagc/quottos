<?php

use App\Actions\Logs\PruneLogs;
use App\Models\ApiRequestLog;
use App\Models\AuditLog;
use App\Models\ModerationTransition;
use App\Models\Quote;
use App\Models\QuoteServe;
use Illuminate\Support\Carbon;

it('deletes the usage log rows and quote serves created before the date, and keeps the others', function () {
    $quote = Quote::factory()->published()->create();
    $oldRequest = ApiRequestLog::factory()->create(['created_at' => '2026-05-31 23:59:59']);
    $request = ApiRequestLog::factory()->create(['created_at' => '2026-06-01 00:00:00']);
    $oldServe = QuoteServe::factory()->for($quote)->create(['created_at' => '2026-05-31 23:59:59']);
    $serve = QuoteServe::factory()->for($quote)->create(['created_at' => '2026-06-01 00:00:00']);

    $deleted = app(PruneLogs::class)->handle(Carbon::parse('2026-06-01 00:00:00'));

    expect($deleted)->toBe(['api_request_logs' => 1, 'quote_serves' => 1]);
    $this->assertModelMissing($oldRequest);
    $this->assertModelExists($request);
    $this->assertModelMissing($oldServe);
    $this->assertModelExists($serve);
});

it('deletes a backlog that takes more than one chunk', function () {
    ApiRequestLog::factory()->count(5)->create(['created_at' => '2026-01-01 00:00:00']);

    $deleted = (new PruneLogs(chunkSize: 2))->handle(Carbon::parse('2026-06-01 00:00:00'));

    expect($deleted['api_request_logs'])->toBe(5);
    $this->assertDatabaseEmpty('api_request_logs');
});

it('keeps the audit log and the moderation history, which are append-only', function () {
    $auditLog = AuditLog::factory()->create(['created_at' => '2026-01-01 00:00:00']);
    $transition = ModerationTransition::factory()->create(['created_at' => '2026-01-01 00:00:00']);

    app(PruneLogs::class)->handle(Carbon::parse('2026-06-01 00:00:00'));

    $this->assertModelExists($auditLog);
    $this->assertModelExists($transition);
});
