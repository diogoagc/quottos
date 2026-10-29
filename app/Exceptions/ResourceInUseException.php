<?php

namespace App\Exceptions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Thrown when a resource can't be deleted because other records still depend on it.
 *
 * Extends ConflictHttpException, so Laravel renders it as 409 Conflict and doesn't report it.
 */
final class ResourceInUseException extends ConflictHttpException
{
    /**
     * Create an exception for a resource that still has related records.
     */
    public static function stillHas(Model $resource, string $dependents): self
    {
        $resourceName = Str::snake(class_basename($resource), ' ');

        return new self("This {$resourceName} cannot be deleted while it still has {$dependents}.");
    }
}
