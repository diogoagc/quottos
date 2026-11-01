<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Adds automatic, unique slug handling to a model.
 *
 * Behavior:
 * - On create:
 *   - if a slug is provided, it is normalized and made unique
 *   - if no slug is provided, it is generated from the source column and made unique
 * - On update:
 *   - the slug is never changed unless the user explicitly updates it
 *   - if the provided slug is blank, the original slug is preserved
 *   - if the provided slug is not blank, it is normalized and made unique
 *
 * Override slugSourceColumn() and/or slugColumn() in your model if needed.
 * Override slugScopeColumns() to make slugs unique per group (e.g. per creator) instead of per table.
 *
 * @mixin Model
 */
trait HasUniqueSlug
{
    protected static function bootHasUniqueSlug(): void
    {
        static::creating(static function (Model $model): void {
            static::handleSlugOnCreating($model);
        });

        static::updating(static function (Model $model): void {
            static::handleSlugOnUpdating($model);
        });
    }

    /**
     * Handle slug generation when creating the model.
     */
    protected static function handleSlugOnCreating(Model $model): void
    {
        $slugColumn = static::slugColumn();
        $sourceColumn = static::slugSourceColumn();

        $value = $model->getAttribute($slugColumn);

        if (blank($value)) {
            $value = $model->getAttribute($sourceColumn);
        }

        $model->setAttribute(
            $slugColumn,
            static::generateUniqueSlug($model, (string) $value)
        );
    }

    /**
     * Handle slug updates when updating the model.
     */
    protected static function handleSlugOnUpdating(Model $model): void
    {
        $slugColumn = static::slugColumn();

        if (! $model->isDirty($slugColumn)) {
            return;
        }

        $slugValue = $model->getAttribute($slugColumn);

        if (blank($slugValue)) {
            $model->setAttribute($slugColumn, $model->getOriginal($slugColumn));

            return;
        }

        $model->setAttribute(
            $slugColumn,
            static::generateUniqueSlug($model, (string) $slugValue, static::modelKey($model))
        );
    }

    /**
     * Build a slug that is unique among the records sharing the model's scope columns.
     */
    protected static function generateUniqueSlug(Model $model, string $value, int|string|null $ignoreId = null): string
    {
        $baseSlug = static::makeSlug($value);

        $uniqueSlug = $baseSlug;
        $suffix = 2;

        while (static::slugExists($model, $uniqueSlug, $ignoreId)) {
            $uniqueSlug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        return $uniqueSlug;
    }

    /**
     * Determine if the slug is already taken by a record sharing the model's scope columns.
     */
    protected static function slugExists(Model $model, string $slug, int|string|null $ignoreId = null): bool
    {
        $query = static::query()
            ->when(
                $ignoreId !== null,
                static fn (Builder $query): Builder => $query->whereKeyNot($ignoreId)
            )
            ->where(static::slugColumn(), $slug);

        foreach (static::slugScopeColumns() as $column) {
            $query->where($column, $model->getAttribute($column));
        }

        return $query->exists();
    }

    /**
     * Columns whose values group the slugs: a slug only has to be unique among records with the same values.
     *
     * @return list<string>
     */
    protected static function slugScopeColumns(): array
    {
        return [];
    }

    /**
     * Convert a value into a slug.
     */
    protected static function makeSlug(string $value): string
    {
        return Str::slug($value);
    }

    /**
     * Get the model key in a strictly typed form.
     */
    protected static function modelKey(Model $model): int|string|null
    {
        $key = $model->getKey();

        return is_int($key) || is_string($key) ? $key : null;
    }

    /**
     * Column used to derive the slug when none is provided.
     */
    protected static function slugSourceColumn(): string
    {
        return 'name';
    }

    /**
     * Column that stores the slug.
     */
    protected static function slugColumn(): string
    {
        return 'slug';
    }
}
