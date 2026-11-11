<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Change the password and delete every token of the user, including the one they authenticated the current request
 * with, so every device, this one included, must log in again with the new password.
 *
 * The password is stored as given; the model's `hashed` cast hashes it on save.
 */
final class UpdatePassword
{
    public function handle(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password): void {
            $user->update(['password' => $password]);

            $user->tokens()->delete();
        });
    }
}
