<?php

namespace App\Actions\User;

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Give admin rights to the registered user with an email. A user who is already an admin is left unchanged.
 *
 * Emails are stored in lowercase, so the caller lowercases the email first, as the Form Requests do.
 */
final class PromoteUserToAdmin
{
    /**
     * `is_admin` isn't fillable, so it is set with forceFill().
     *
     * @return bool whether the user was promoted: `false` when they already were an admin
     *
     * @throws ModelNotFoundException<User> when no user has the email
     */
    public function handle(string $email): bool
    {
        $user = User::query()
            ->where('email', $email)
            ->firstOrFail();

        if ($user->isAdmin()) {
            return false;
        }

        $user->forceFill(['is_admin' => true])->save();

        return true;
    }
}
