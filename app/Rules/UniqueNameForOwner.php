<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Fails when the owner already has a record with the same name, ignoring case.
 *
 * Rule::unique() can't do this: it always compares the column exactly. The database backs the rule
 * with a unique (created_by, lower(name)) index.
 */
final class UniqueNameForOwner implements ValidationRule
{
    /**
     * @param  class-string<Model>  $model  the model whose `name` must be unique per owner
     * @param  string|null  $ownerId  the user who owns the record being created or renamed
     * @param  Model|null  $ignore  the record being renamed, so it doesn't clash with itself
     */
    public function __construct(
        private readonly string $model,
        private readonly ?string $ownerId,
        private readonly ?Model $ignore = null,
    ) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $nameIsTaken = $this->model::query()
            ->where('created_by', $this->ownerId)
            ->whereRaw('lower(name) = lower(?)', [$value])
            ->when($this->ignore, fn (Builder $query, Model $ignore): Builder => $query->whereKeyNot($ignore->getKey()))
            ->exists();

        if ($nameIsTaken) {
            $fail('The :attribute has already been taken.');
        }
    }
}
