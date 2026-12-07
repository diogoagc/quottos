<?php

use App\Console\Commands\PruneExpiredTokensCommand;
use App\Console\Commands\PruneLogsCommand;
use App\Console\Commands\PruneUnverifiedUsersCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * In production, Laravel Cloud's scheduler, turned on in the App cluster's settings, calls `php artisan schedule:run`
 * every minute.
 */
Schedule::command(PruneExpiredTokensCommand::class)->daily();
Schedule::command(PruneLogsCommand::class)->daily();
Schedule::command(PruneUnverifiedUsersCommand::class)->daily();
