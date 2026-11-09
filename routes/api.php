<?php

use App\Http\Controllers\Api\V1\Auth\AccessTokenController;
use App\Http\Controllers\Api\V1\Auth\AllAccessTokensController;
use App\Http\Controllers\Api\V1\Auth\CurrentUserController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetTokenController;
use App\Http\Controllers\Api\V1\Auth\RegisteredUserController;
use App\Http\Controllers\Api\V1\AuthorController;
use App\Http\Controllers\Api\V1\AuthorModerationController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CategoryModerationController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\QuoteModerationController;
use App\Http\Controllers\Api\V1\RandomQuoteController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:register')->name('register');
        Route::post('/login', [AccessTokenController::class, 'store'])->middleware('throttle:login')->name('login');
        Route::post('/forgot-password', [PasswordResetTokenController::class, 'store'])->middleware('throttle:password-reset')->name('password.forgot');
        Route::post('/reset-password', [PasswordResetController::class, 'store'])->middleware('throttle:password-reset')->name('password.reset');

        /*
         * What an account needs to verify its email address works before it is verified: seeing the account and
         * fixing its email, getting a verification link and using it, and logging out.
         */
        Route::middleware(['auth:sanctum', 'throttle:writes'])->group(function () {
            Route::post('/logout', [AccessTokenController::class, 'destroy'])->name('logout');
            Route::post('/logout-all', [AllAccessTokensController::class, 'destroy'])->name('logout-all');
            Route::get('/user', [CurrentUserController::class, 'show'])->name('me');
            Route::patch('/user', [CurrentUserController::class, 'update'])->middleware('throttle:verification')->name('me.update');
            Route::post('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'store'])->middleware(['signed', 'throttle:verification'])->name('verification.verify');
            Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])->middleware('throttle:verification')->name('verification.send');
        });

        Route::middleware(['auth:sanctum', 'verified', 'throttle:writes'])->group(function () {
            Route::delete('/user', [CurrentUserController::class, 'destroy'])->middleware('throttle:current-password')->name('me.destroy');
            Route::put('/password', [PasswordController::class, 'update'])->middleware('throttle:current-password')->name('password.update');
        });
    });

    Route::get('/quotes/random', [RandomQuoteController::class, 'show'])->name('quotes.random');

    Route::middleware(['auth:sanctum', 'verified', 'throttle:writes'])->group(function () {
        Route::apiResource('authors', AuthorController::class);
        Route::apiResource('categories', CategoryController::class);
        Route::apiResource('quotes', QuoteController::class);

        Route::apiSingleton('authors.moderation', AuthorModerationController::class)->only('update');
        Route::apiSingleton('categories.moderation', CategoryModerationController::class)->only('update');
        Route::apiSingleton('quotes.moderation', QuoteModerationController::class)->only('update');

        Route::apiResource('users', UserController::class)->except('store');
    });
});
