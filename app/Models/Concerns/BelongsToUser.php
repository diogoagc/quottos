<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToUser
{
    protected static function bootBelongsToUser(): void
    {
        static::creating(static function (Model $model): void {
            static::handleUserOnCreating($model);
        });
    }

    /**
     * Assign the authenticated user to the model when creating it.
     */
    protected static function handleUserOnCreating(Model $model): void
    {
        $userIdColumn = static::userIdColumn();

        if (! filled($model->getAttribute($userIdColumn)) && ($userId = auth()->id())) {
            $model->setAttribute($userIdColumn, $userId);
        }
    }

    /**
     * Column that stores the user id.
     */
    protected static function userIdColumn(): string
    {
        return 'user_id';
    }

    /** @return BelongsTo<User, static> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, static::userIdColumn());
    }
}
