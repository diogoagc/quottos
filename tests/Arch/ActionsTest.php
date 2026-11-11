<?php

arch('actions are final classes that do their one job in handle()')
    ->expect('App\Actions')
    ->classes()
    ->toBeFinal()
    ->toHaveMethod('handle');

arch('actions are only called from the edges: controllers, middleware, commands and jobs')
    ->expect('App\Actions')
    ->toOnlyBeUsedIn([
        'App\Http\Controllers',
        'App\Http\Middleware',
        'App\Console\Commands',
        'App\Jobs',
    ]);
