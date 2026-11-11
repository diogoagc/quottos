<?php

use App\Http\Controllers\Controller;

arch('controllers are final and extend the base controller')
    ->expect('App\Http\Controllers\Api')
    ->toBeFinal()
    ->toExtend(Controller::class);

arch('controllers leave queries to the services and actions')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\DB');
