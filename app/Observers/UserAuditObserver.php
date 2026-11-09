<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\User;

/**
 * Audits what happens to accounts: `user.deleted` (by the user or an admin), `user.promoted` and `user.demoted`.
 *
 * No attribute of the account is kept: who acted and on whom is enough.
 */
final class UserAuditObserver
{
    /**
     * Audit a change of the admin flag.
     */
    public function updated(User $user): void
    {
        if ($user->wasChanged('is_admin')) {
            AuditLog::record($user->isAdmin() ? 'user.promoted' : 'user.demoted', $user);
        }
    }

    /**
     * Audit the deletion of the account, with its content.
     */
    public function deleted(User $user): void
    {
        AuditLog::record('user.deleted', $user);
    }
}
