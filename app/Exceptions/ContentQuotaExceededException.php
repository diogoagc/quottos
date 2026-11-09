<?php

namespace App\Exceptions;

use App\Models\User;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Thrown when a user who already owns as many quotes, authors and categories as an account may creates another one.
 *
 * It is a quota on what an account keeps, not a rate limit. Extends ConflictHttpException, so Laravel renders it as
 * 409 Conflict and doesn't report it.
 */
final class ContentQuotaExceededException extends ConflictHttpException
{
    /**
     * Create an exception for an account that has reached the quota.
     */
    public static function reached(): self
    {
        $quota = User::CONTENT_QUOTA;

        return new self("An account can own at most {$quota} quotes, authors and categories in total. Delete some before creating more.");
    }
}
