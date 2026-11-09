<?php

namespace App\Exceptions;

use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Thrown when an admin's moderation decision no longer fits the record.
 *
 * Extends ConflictHttpException, so Laravel renders it as 409 Conflict and doesn't report it.
 */
final class ModerationConflictException extends ConflictHttpException
{
    /**
     * Create an exception for a decision about a revision that has been edited since.
     */
    public static function staleRevision(Quote|Author|Category $subject, int $reviewedRevision): self
    {
        $subjectName = self::subjectName($subject);

        return new self("This {$subjectName} has changed since revision {$reviewedRevision}. Review revision {$subject->revision} before moderating it.");
    }

    /**
     * Create an exception for a decision about a record that isn't waiting for one.
     */
    public static function notPending(Quote|Author|Category $subject): self
    {
        $subjectName = self::subjectName($subject);

        return new self("Only a pending {$subjectName} can be moderated, and this one is {$subject->status->value}.");
    }

    /**
     * The record's type in words, e.g. `quote`.
     */
    private static function subjectName(Quote|Author|Category $subject): string
    {
        return Str::snake(class_basename($subject), ' ');
    }
}
