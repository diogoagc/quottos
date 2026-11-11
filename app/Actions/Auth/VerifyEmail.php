<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;

/**
 * Mark the user's email address as verified. An address that is already verified keeps its first date.
 */
final class VerifyEmail
{
    public function handle(User $user): void
    {
        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }
    }
}
