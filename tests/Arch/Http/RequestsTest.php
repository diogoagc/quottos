<?php

arch('form requests are final')
    ->expect('App\Http\Requests')
    ->toBeFinal();

arch('form requests only live in the Requests folder')
    ->expect('App')
    ->not->toHaveSuffix('Request')
    ->ignoring('App\Http\Requests');

arch('form requests decide who may send them')
    ->expect('App\Http\Requests')
    ->toHaveMethod('authorize');
