<?php

use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

/*
 * The root describes the API. It needs no session or cookie, so it leaves the `web` middleware group out.
 */
Route::get('/', [HomeController::class, 'show'])->withoutMiddleware('web')->name('home');
