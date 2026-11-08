<?php

namespace App\Policies;

use App\Models\Author;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class AuthorPolicy
{
    /**
     * Perform pre-authorization checks.
     */
    public function before(User $user, string $ability): ?bool
    {
        return $user->isAdmin() ? true : null;
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Author $author): Response
    {
        return $this->ownerOnly($user, $author);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Author $author): Response
    {
        return $this->ownerOnly($user, $author);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Author $author): Response
    {
        return $this->ownerOnly($user, $author);
    }

    /**
     * Determine whether the user can validate the model or remove its validation.
     *
     * Only admins can, through `before()`. The owner gets a 403, and anyone else a 404, so they can't learn the author exists.
     */
    public function validate(User $user, Author $author): Response
    {
        return $author->isOwnedBy($user) ? Response::deny() : Response::denyAsNotFound();
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Author $author): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Author $author): bool
    {
        return false;
    }

    /**
     * Authors are private: anyone but the owner gets a 404, so they can't learn the author exists.
     */
    private function ownerOnly(User $user, Author $author): Response
    {
        return $author->isOwnedBy($user) ? Response::allow() : Response::denyAsNotFound();
    }
}
