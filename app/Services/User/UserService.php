<?php

namespace App\Services\User;

use App\Models\User;

final class UserService
{
    public function findByEmail(string $email): ?User
    {
        return User::query()
            ->where('email', $email)
            ->first();
    }

    /**
     * `is_admin` isn't fillable, so it is set with forceFill().
     */
    public function promoteToAdmin(User $user): void
    {
        $user->forceFill(['is_admin' => true])->save();
    }
}
