<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

it('runs :dataset every day at midnight', function (string $command) {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event): bool => str_contains((string) $event->command, $command));

    expect($events)->toHaveCount(1);
    expect($events->first()->expression)->toBe('0 0 * * *');
})->with([
    'app:prune-expired-tokens',
    'app:prune-logs',
    'app:prune-unverified-users',
]);
