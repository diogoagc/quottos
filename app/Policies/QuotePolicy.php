<?php

namespace App\Policies;

use App\Models\Quote;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class QuotePolicy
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
     *
     * The list only holds the quotes the user may see (the `visibleTo` scope).
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the model.
     *
     * Users see their own quotes and the published ones. Anything else is a 404, so they can't learn that a pending
     * or rejected quote exists.
     */
    public function view(User $user, Quote $quote): Response
    {
        return $quote->isOwnedBy($user) || $quote->isPublished() ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Determine whether anyone, guests included, can get a random quote. Only published quotes are picked.
     */
    public function viewRandom(?User $user): bool
    {
        return true;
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
    public function update(User $user, Quote $quote): Response
    {
        return $quote->isOwnedBy($user) ? Response::allow() : $this->denyOthers($user, $quote);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Quote $quote): Response
    {
        return $quote->isOwnedBy($user) ? Response::allow() : $this->denyOthers($user, $quote);
    }

    /**
     * Determine whether the user can approve or reject the model.
     *
     * Only admins can, through `before()`. The owner gets a 403, and so does anyone who may see the quote.
     */
    public function moderate(User $user, Quote $quote): Response
    {
        return $quote->isOwnedBy($user) ? Response::deny() : $this->denyOthers($user, $quote);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Quote $quote): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Quote $quote): bool
    {
        return false;
    }

    /**
     * Refuse another user's quote: a 403 when they may see it, else a 404, so they can't learn it exists.
     */
    private function denyOthers(User $user, Quote $quote): Response
    {
        return $this->view($user, $quote)->allowed() ? Response::deny() : Response::denyAsNotFound();
    }
}
