<?php

arch('repositories are final')
    ->expect('App\Repositories')
    ->toBeFinal()
    ->toHaveSuffix('Repository');

arch('repositories only live in the Repositories folder')
    ->expect('App')
    ->not->toHaveSuffix('Repository')
    ->ignoring('App\Repositories');

arch('repositories are only used by services')
    ->expect('App\Repositories')
    ->toOnlyBeUsedIn('App\Services');

arch('repositories leave transactions to the services')
    ->expect('App\Repositories')
    ->not->toUse('Illuminate\Support\Facades\DB');

arch('only services and providers use the DB facade')
    ->expect('App')
    ->not->toUse('Illuminate\Support\Facades\DB')
    ->ignoring([
        'App\Services',
        'App\Providers',
    ]);

arch('repositories are given the user instead of reading the logged-in one')
    ->expect('App\Repositories')
    ->not->toUse([
        'auth',
        'Illuminate\Support\Facades\Auth',
    ]);
