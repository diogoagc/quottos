<?php

namespace App\Services\Category;

use App\Dtos\Category\StoreCategoryDto;
use App\Dtos\Category\UpdateCategoryDto;
use App\Exceptions\ResourceInUseException;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\QueryBuilder;

final class CategoryService
{
    /**
     * Paginate categories using the request's `filter`, `sort` and `include` query parameters.
     *
     * - Scope: categories are private, so users list only their own, while admins list everyone's.
     * - Filters: `name` (partial match, commas included), `mine` (0/1, the user's categories) and `validated` (0/1).
     * - Sorts: `created_at` and `name`. Newest first by default.
     * - Includes: `quotes` and `creator`. They are eager loaded, so the resource never loads them one category at a time.
     *
     * @return LengthAwarePaginator<int, Category>
     */
    public function paginate(User $user, int $perPage = 15): LengthAwarePaginator
    {
        $categories = Category::query()->when(
            ! $user->isAdmin(),
            fn (Builder $query): Builder => $query->ownedBy($user),
        );

        return QueryBuilder::for($categories)
            ->allowedFilters(
                AllowedFilter::partial('name')->delimiter(''),
                AllowedFilter::callback('mine', function (Builder $query, mixed $value) use ($user): Builder {
                    /** @var Builder<Category> $query */
                    return $query->when(
                        filter_var($value, FILTER_VALIDATE_BOOLEAN),
                        fn (Builder $query): Builder => $query->ownedBy($user),
                    );
                }),
                AllowedFilter::callback('validated', function (Builder $query, mixed $value): Builder {
                    /** @var Builder<Category> $query */
                    return filter_var($value, FILTER_VALIDATE_BOOLEAN)
                        ? $query->validated()
                        : $query->notValidated();
                }),
            )
            ->allowedSorts('created_at', 'name')
            ->defaultSort('-created_at', '-id')
            ->allowedIncludes(
                AllowedInclude::relationship('quotes'),
                AllowedInclude::relationship('creator'),
            )
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @throws ValidationException
     */
    public function create(StoreCategoryDto $payload): Category
    {
        try {
            return Category::query()->create($payload->toArray());
        } catch (UniqueConstraintViolationException) {
            throw $this->nameTaken();
        }
    }

    /**
     * @throws ValidationException
     */
    public function update(Category $category, UpdateCategoryDto $payload): Category
    {
        try {
            $category->update($payload->toArray());
        } catch (UniqueConstraintViolationException) {
            throw $this->nameTaken();
        }

        return $category;
    }

    /**
     * The row is locked before the check, so a quote tagged in between gets a 409 instead of a foreign key error.
     *
     * @throws ResourceInUseException
     */
    public function delete(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            Category::query()->whereKey($category->getKey())->lockForUpdate()->first();

            if ($category->quotes()->exists()) {
                throw ResourceInUseException::stillHas($category, 'quotes');
            }

            $category->delete();
        });
    }

    /**
     * A category that is already validated keeps its first validator and date.
     */
    public function validate(Category $category, User $validator): Category
    {
        if (! $category->isValidated()) {
            $category->markAsValidatedBy($validator);
            $category->save();
        }

        return $category;
    }

    public function unvalidate(Category $category): void
    {
        $category->markAsNotValidated();
        $category->save();
    }

    /**
     * Two requests with the same name can both pass `UniqueNameForOwner` before either one is saved. The second one
     * then hits the `(created_by, lower(name))` unique index, and gets the rule's 422 instead of a 500.
     */
    private function nameTaken(): ValidationException
    {
        return ValidationException::withMessages([
            'name' => __('validation.unique', ['attribute' => 'name']),
        ]);
    }
}
