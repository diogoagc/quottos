<?php

use Illuminate\Contracts\Support\Arrayable;

arch('DTOs are immutable and arrayable')
    ->expect('App\Dtos')
    ->toBeFinal()
    ->toBeReadonly()
    ->toImplement(Arrayable::class)
    ->toHaveMethod('fromArray')
    ->toHaveSuffix('Dto');

arch('DTOs only live in the Dtos folder')
    ->expect('App')
    ->not->toHaveSuffix('Dto')
    ->ignoring('App\Dtos');

arch('DTOs are only built by form requests and read by services and actions')
    ->expect('App\Dtos')
    ->toOnlyBeUsedIn([
        'App\Http\Requests',
        'App\Services',
        'App\Actions',
    ]);
