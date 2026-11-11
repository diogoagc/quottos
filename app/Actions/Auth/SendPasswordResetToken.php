<?php

namespace App\Actions\Auth;

use Illuminate\Support\Facades\Password;

/**
 * Email the user a password reset token through the password broker.
 *
 * The broker's status is ignored on purpose: an unknown email and a token requested again within the broker's
 * throttle look the same as a sent one, so the response can't reveal which emails have an account.
 */
final class SendPasswordResetToken
{
    public function handle(string $email): void
    {
        Password::sendResetLink(['email' => $email]);
    }
}
