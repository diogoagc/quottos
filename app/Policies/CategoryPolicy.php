<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class CategoryPolicy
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
    public function view(User $user, Category $category): Response
    {
        return $this->ownerOnly($user, $category);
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
    public function update(User $user, Category $category): Response
    {
        return $this->ownerOnly($user, $category);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Category $category): Response
    {
        return $this->ownerOnly($user, $category);
    }

    /**
     * Determine whether the user can validate the model or remove its validation.
     *
     * Only admins can, through `before()`. The owner gets a 403, and anyone else a 404, so they can't learn the category exists.
     */
    public function validate(User $user, Category $category): Response
    {
        return $category->isOwnedBy($user) ? Response::deny() : Response::denyAsNotFound();
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Category $category): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Category $category): bool
    {
        return false;
    }

    /**
     * Categories are private: anyone but the owner gets a 404, so they can't learn the category exists.
     */
    private function ownerOnly(User $user, Category $category): Response
    {
        return $category->isOwnedBy($user) ? Response::allow() : Response::denyAsNotFound();
    }
}
