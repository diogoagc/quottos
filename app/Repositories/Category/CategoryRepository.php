<?php

namespace App\Repositories\Category;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\QueryBuilder;

final class CategoryRepository
{
    /**
     * Paginate categories using the request's `filter`, `sort` and `include` query parameters.
     *
     * - Scope: only the categories of `$ownedBy`, or every category when it's null.
     * - Filters: `name` (partial match, commas included), `mine` and `validated` (0/1).
     * - Sorts: `created_at` and `name`. Newest first by default.
     * - Includes: `quotes` and `creator`. They are eager loaded, so the resource never loads them one category at a time.
     *
     * @return LengthAwarePaginator<int, Category>
     */
    public function paginate(int $perPage = 15, ?User $ownedBy = null): LengthAwarePaginator
    {
        $categories = Category::query()->when(
            $ownedBy,
            fn (Builder $query, User $owner): Builder => $query->ownedBy($owner),
        );

        return QueryBuilder::for($categories)
            ->allowedFilters(
                AllowedFilter::partial('name')->delimiter(''),
                AllowedFilter::callback('mine', fn (Builder $query, mixed $value): Builder => $query->when(
                    filter_var($value, FILTER_VALIDATE_BOOLEAN),
                    fn (Builder $query): Builder => $query->ownedBy(auth()->user()),
                )),
                AllowedFilter::callback('validated', fn (Builder $query, mixed $value): Builder => filter_var($value, FILTER_VALIDATE_BOOLEAN)
                    ? $query->validated()
                    : $query->notValidated()),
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

    public function find(int $id): ?Category
    {
        return Category::query()->find($id);
    }

    public function create(array $data): Category
    {
        return Category::query()->create($data);
    }

    public function update(Category $category, array $data): Category
    {
        $category->update($data);

        return $category;
    }

    /**
     * Lock the category's row until the transaction ends, so no quote can be attached to it in the meantime.
     */
    public function lockForUpdate(Category $category): void
    {
        Category::query()->whereKey($category->getKey())->lockForUpdate()->first();
    }

    public function hasQuotes(Category $category): bool
    {
        return $category->quotes()->exists();
    }

    public function delete(Category $category): bool
    {
        return $category->delete();
    }
}
