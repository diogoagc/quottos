<?php

namespace App\Actions\Auth;

use Illuminate\Support\Facades\Password;

/**
 * Email the user a password reset token through the password broker.
 *
 * The broker's status is ignored on purpose: an unknown email and a token requested again within the broker's
 * throttle look the same as a sent one, so the response can't reveal which emails have an account. A mailer that fails
 * is reported instead of thrown for the same reason: only an email with an account would answer 500.
 */
final class SendPasswordResetToken
{
    public function handle(string $email): void
    {
        rescue(fn () => Password::sendResetLink(['email' => $email]));
    }
}
