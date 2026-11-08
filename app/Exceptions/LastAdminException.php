<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Thrown when a change would leave the application without an admin.
 *
 * Extends ConflictHttpException, so Laravel renders it as 409 Conflict and doesn't report it.
 */
final class LastAdminException extends ConflictHttpException
{
    /**
     * Create an exception for demoting the only admin left.
     */
    public static function cannotDemote(): self
    {
        return new self('The last admin cannot be demoted.');
    }

    /**
     * Create an exception for deleting the only admin left.
     */
    public static function cannotDelete(): self
    {
        return new self('The last admin cannot be deleted.');
    }
}
