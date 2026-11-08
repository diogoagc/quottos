<?php

arch('services are final')
    ->expect('App\Services')
    ->toBeFinal()
    ->toHaveSuffix('Service');

arch('services only live in the Services folder')
    ->expect('App')
    ->not->toHaveSuffix('Service')
    ->ignoring('App\Services');

arch('services are only used by controllers and commands')
    ->expect('App\Services')
    ->toOnlyBeUsedIn([
        'App\Http\Controllers',
        'App\Console\Commands',
    ]);
