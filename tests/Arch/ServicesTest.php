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

arch('only services, actions and providers use the DB facade')
    ->expect('App')
    ->not->toUse('Illuminate\Support\Facades\DB')
    ->ignoring([
        'App\Services',
        'App\Actions',
        'App\Providers',
    ]);

arch('services are given the user instead of reading the logged-in one')
    ->expect('App\Services')
    ->not->toUse([
        'auth',
        'Illuminate\Support\Facades\Auth',
    ]);

arch('services run their own queries instead of going through a repository layer')
    ->expect('App')
    ->not->toHaveSuffix('Repository');
