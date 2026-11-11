<?php

namespace App\Actions\Auth;

use App\Models\User;

/**
 * Delete every token of the user, including the one they authenticated the current request with.
 */
final class LogOutAllDevices
{
    public function handle(User $user): void
    {
        $user->tokens()->delete();
    }
}
