<?php

arch('middleware go through actions instead of touching the database')
    ->expect('App\Http\Middleware')
    ->not->toUse([
        'App\Models',
        'Illuminate\Support\Facades\DB',
    ]);
