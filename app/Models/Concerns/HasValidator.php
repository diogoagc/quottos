<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait HasValidator
{
    /**
     * Cast the validator columns to their native types.
     */
    protected function initializeHasValidator(): void
    {
        $this->mergeCasts([
            static::validatorIdColumn() => 'integer',
            static::validatedAtColumn() => 'datetime',
        ]);
    }

    /**
     * Column that stores the validator id.
     */
    protected static function validatorIdColumn(): string
    {
        return 'validated_by';
    }

    /**
     * Column that stores the validation timestamp.
     */
    protected static function validatedAtColumn(): string
    {
        return 'validated_at';
    }

    /**
     * Get the user that validated the model.
     *
     * @return BelongsTo<User, static>
     */
    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, static::validatorIdColumn());
    }

    /**
     * Determine whether the model has been validated.
     */
    public function isValidated(): bool
    {
        return filled($this->getAttribute(static::validatorIdColumn()));
    }

    /**
     * Mark the model as validated by the given user or the authenticated user.
     */
    public function validateBy(?User $user = null): void
    {
        $user ??= auth()->user();

        if (! $user) {
            return;
        }

        $this->forceFill([
            static::validatorIdColumn() => $user->getKey(),
            static::validatedAtColumn() => now(),
        ])->save();
    }

    /**
     * Remove validation data from the model.
     */
    public function unvalidate(): void
    {
        $this->forceFill([
            static::validatorIdColumn() => null,
            static::validatedAtColumn() => null,
        ])->save();
    }

    /**
     * Scope validated records.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function validated(Builder $query): void
    {
        $query->whereNotNull(static::validatorIdColumn());
    }

    /**
     * Scope non-validated records.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function notValidated(Builder $query): void
    {
        $query->whereNull(static::validatorIdColumn());
    }
}
