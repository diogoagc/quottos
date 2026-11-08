<?php

arch('commands only live in the Commands folder')
    ->expect('App')
    ->not->toHaveSuffix('Command')
    ->ignoring('App\Console\Commands');

arch('commands go through services instead of touching the database')
    ->expect('App\Console\Commands')
    ->not->toUse([
        'App\Models',
        'App\Repositories',
        'Illuminate\Support\Facades\DB',
    ]);
