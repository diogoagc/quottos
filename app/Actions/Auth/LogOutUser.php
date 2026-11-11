<?php

namespace App\Actions\Auth;

use App\Models\User;

/**
 * Delete the token the user authenticated the current request with.
 */
final class LogOutUser
{
    public function handle(User $user): void
    {
        $user->currentAccessToken()->delete();
    }
}
