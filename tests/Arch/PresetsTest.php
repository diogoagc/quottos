<?php

use App\Http\Controllers\Api\V1\AuthController;

arch('the code is free of debugging and deprecated PHP functions')
    ->preset()->php();

arch('the code avoids insecure PHP functions')
    ->preset()->security();

/**
 * The preset only allows resource methods on controllers.
 * AuthController still has register, login, me and logout actions, so it is left out until it is split up.
 */
arch('the code follows the Laravel conventions')
    ->preset()->laravel()
    ->ignoring(AuthController::class);
