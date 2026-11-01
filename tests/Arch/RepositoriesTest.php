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
