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
     * Determine whether the user can list the users.
     *
     * Only admins can, through `before()`.
     */
    public function viewAny(User $user): bool
    {
        return false;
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

    /**
     * Determine whether the user can update the model, including its admin flag.
     *
     * Only admins can, through `before()`, so users can't promote themselves.
     */
    public function update(User $user, User $model): bool
    {
        return false;
    }

    /**
     * Determine whether the user can delete the model.
     *
     * Only admins can, through `before()`.
     */
    public function delete(User $user, User $model): bool
    {
        return false;
    }
}
