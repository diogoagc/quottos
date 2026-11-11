<?php

namespace App\Actions\Auth;

use App\Models\User;

/**
 * Email the user a new verification link, unless their address is already verified.
 */
final class SendEmailVerificationLink
{
    public function handle(User $user): void
    {
        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }
    }
}
