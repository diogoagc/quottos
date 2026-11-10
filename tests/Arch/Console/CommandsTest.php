<?php

arch('commands only live in the Commands folder')
    ->expect('App')
    ->not->toHaveSuffix('Command')
    ->ignoring('App\Console\Commands');

arch('commands go through services or actions instead of touching the database')
    ->expect('App\Console\Commands')
    ->not->toUse([
        'App\Models',
        'Illuminate\Support\Facades\DB',
    ]);
