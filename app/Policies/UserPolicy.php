<?php

namespace App\Policies;

use App\Models\User;

final class UserPolicy
{
    /**
     * Perform pre-authorization checks.
     */
    public function before(User $user, string $ability): ?bool
    {
        return $user->isAdmin() ? true : null;
    }

    /**
     * Determine whether the user can view the model, including its email and admin flag.
     *
     * Users only see their own account. Others only see the public part, e.g. as the creator of a quote.
     */
    public function view(User $user, User $model): bool
    {
        return $user->is($model);
    }
}
