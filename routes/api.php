<?php

use App\Http\Controllers\Api\V1\Auth\AccessTokenController;
use App\Http\Controllers\Api\V1\Auth\AllAccessTokensController;
use App\Http\Controllers\Api\V1\Auth\CurrentUserController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetTokenController;
use App\Http\Controllers\Api\V1\Auth\RegisteredUserController;
use App\Http\Controllers\Api\V1\AuthorController;
use App\Http\Controllers\Api\V1\AuthorValidationController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CategoryValidationController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\QuoteValidationController;
use App\Http\Controllers\Api\V1\RandomQuoteController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:register')->name('register');
        Route::post('/login', [AccessTokenController::class, 'store'])->middleware('throttle:login')->name('login');
        Route::post('/forgot-password', [PasswordResetTokenController::class, 'store'])->middleware('throttle:password-reset')->name('password.forgot');
        Route::post('/reset-password', [PasswordResetController::class, 'store'])->middleware('throttle:password-reset')->name('password.reset');

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/logout', [AccessTokenController::class, 'destroy'])->name('logout');
            Route::post('/logout-all', [AllAccessTokensController::class, 'destroy'])->name('logout-all');
            Route::get('/user', [CurrentUserController::class, 'show'])->name('me');
            Route::patch('/user', [CurrentUserController::class, 'update'])->name('me.update');
            Route::delete('/user', [CurrentUserController::class, 'destroy'])->middleware('throttle:current-password')->name('me.destroy');
            Route::put('/password', [PasswordController::class, 'update'])->middleware('throttle:current-password')->name('password.update');
        });
    });

    Route::get('/quotes/random', [RandomQuoteController::class, 'show'])->name('quotes.random');

    Route::middleware('auth:sanctum')->group(function () {
        Route::apiResource('authors', AuthorController::class);
        Route::apiResource('categories', CategoryController::class);
        Route::apiResource('quotes', QuoteController::class);

        Route::apiSingleton('authors.validation', AuthorValidationController::class)->creatable()->only(['store', 'destroy']);
        Route::apiSingleton('categories.validation', CategoryValidationController::class)->creatable()->only(['store', 'destroy']);
        Route::apiSingleton('quotes.validation', QuoteValidationController::class)->creatable()->only(['store', 'destroy']);

        Route::apiResource('users', UserController::class)->except('store');
    });
});
