<?php

namespace App\Repositories\Quote;

use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\QueryBuilder;

final class QuoteRepository
{
    /**
     * Paginate quotes using the request's `filter`, `sort` and `include` query parameters.
     *
     * - Filters: `author` and `category` (ids), `mine` (0/1, the viewer's quotes), `validated` (0/1), and `search` (partial match on the content, commas included).
     * - Sorts: `created_at` and `content`. Newest first by default.
     * - Includes: `author`, `categories` and `creator`. They are eager loaded, so the resource never loads them one quote at a time.
     *
     * @return LengthAwarePaginator<int, Quote>
     */
    public function paginate(User $viewer, int $perPage = 15): LengthAwarePaginator
    {
        return QueryBuilder::for(Quote::class)
            ->allowedFilters(
                AllowedFilter::exact('author', 'author_id'),
                AllowedFilter::exact('category', 'categories.id'),
                AllowedFilter::callback('mine', fn (Builder $query, mixed $value): Builder => $query->when(
                    filter_var($value, FILTER_VALIDATE_BOOLEAN),
                    fn (Builder $query): Builder => $query->ownedBy($viewer),
                )),
                AllowedFilter::callback('validated', fn (Builder $query, mixed $value): Builder => filter_var($value, FILTER_VALIDATE_BOOLEAN)
                    ? $query->validated()
                    : $query->notValidated()),
                AllowedFilter::partial('search', 'content')->delimiter(''),
            )
            ->allowedSorts('created_at', 'content')
            ->defaultSort('-created_at', '-id')
            ->allowedIncludes(
                AllowedInclude::relationship('author'),
                AllowedInclude::relationship('categories'),
                AllowedInclude::relationship('creator'),
            )
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $data): Quote
    {
        return Quote::query()->create($data);
    }

    public function update(Quote $quote, array $data): Quote
    {
        $quote->update($data);

        return $quote;
    }

    /**
     * @param  list<int>  $categoryIds
     */
    public function syncCategories(Quote $quote, array $categoryIds): void
    {
        $quote->categories()->sync($categoryIds);
    }

    /**
     * Load the given relationships onto the quote.
     *
     * @param  list<string>  $relations
     */
    public function loadRelations(Quote $quote, array $relations): Quote
    {
        return $quote->load($relations);
    }

    public function delete(Quote $quote): bool
    {
        return $quote->delete();
    }
}
