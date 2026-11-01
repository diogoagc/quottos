<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait HasCreator
{
    protected static function bootHasCreator(): void
    {
        static::creating(static function (Model $model): void {
            static::handleCreatorOnCreating($model);
        });
    }

    /**
     * Cast the creator id so ownership checks compare integers.
     */
    protected function initializeHasCreator(): void
    {
        $this->mergeCasts([
            static::creatorIdColumn() => 'integer',
        ]);
    }

    /**
     * Assign the authenticated user as creator when creating the model.
     */
    protected static function handleCreatorOnCreating(Model $model): void
    {
        $creatorIdColumn = static::creatorIdColumn();

        if (filled($model->getAttribute($creatorIdColumn))) {
            return;
        }

        $userId = auth()->id();

        if ($userId !== null) {
            $model->setAttribute($creatorIdColumn, $userId);
        }
    }

    /**
     * Column that stores the creator id.
     */
    protected static function creatorIdColumn(): string
    {
        return 'created_by';
    }

    /**
     * Get the creator of the model.
     *
     * @return BelongsTo<User, static>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, static::creatorIdColumn());
    }

    /**
     * Determine if the model is owned by the given user.
     */
    public function isOwnedBy(User $user): bool
    {
        return $this->{static::creatorIdColumn()} === $user->id;
    }

    /**
     * Scope records created by the given user.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function ownedBy(Builder $query, User $user): void
    {
        $query->where(static::creatorIdColumn(), $user->getKey());
    }
}
