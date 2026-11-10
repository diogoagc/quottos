<?php

namespace App\Actions\Auth;

use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Password;

/**
 * Delete the password reset tokens that have expired, older than the broker's `expire` (60 minutes).
 *
 * The broker's own repository deletes them, with the same expiry it checks when a token is used.
 */
final class PruneExpiredPasswordResetTokens
{
    public function handle(): void
    {
        /** @var PasswordBroker $broker */
        $broker = Password::broker();

        $broker->getRepository()->deleteExpired();
    }
}
