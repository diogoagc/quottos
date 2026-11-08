<?php

namespace App\Services\Quote;

use App\Dtos\Quote\StoreQuoteDto;
use App\Dtos\Quote\UpdateQuoteDto;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\QueryBuilder;

final class QuoteService
{
    /**
     * Paginate quotes using the request's `filter`, `sort` and `include` query parameters.
     *
     * - Scope: quotes are public, so everyone lists every quote, and `filter[mine]` narrows to the user's own.
     * - Filters: `author` and `category` (ids), `mine` (0/1, the user's quotes), `validated` (0/1), and `search` (partial match on the content, commas included).
     * - Sorts: `created_at` and `content`. Newest first by default.
     * - Includes: `author`, `categories` and `creator`. They are eager loaded, so the resource never loads them one quote at a time.
     *
     * @return LengthAwarePaginator<int, Quote>
     */
    public function paginate(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return QueryBuilder::for(Quote::class)
            ->allowedFilters(
                AllowedFilter::exact('author', 'author_id'),
                AllowedFilter::exact('category', 'categories.id'),
                AllowedFilter::callback('mine', function (Builder $query, mixed $value) use ($user): Builder {
                    /** @var Builder<Quote> $query */
                    return $query->when(
                        filter_var($value, FILTER_VALIDATE_BOOLEAN),
                        fn (Builder $query): Builder => $query->ownedBy($user),
                    );
                }),
                AllowedFilter::callback('validated', function (Builder $query, mixed $value): Builder {
                    /** @var Builder<Quote> $query */
                    return filter_var($value, FILTER_VALIDATE_BOOLEAN)
                        ? $query->validated()
                        : $query->notValidated();
                }),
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

    /**
     * Pick one quote at random using the request's `filter` query parameter.
     *
     * - Filters: `category` (id) narrows the pick to the quotes in that category.
     * - The author and categories are eager loaded, so the resource can always include them.
     *
     * @throws ModelNotFoundException<Quote> when no quote matches.
     */
    public function random(): Quote
    {
        return QueryBuilder::for(Quote::class)
            ->allowedFilters(AllowedFilter::exact('category', 'categories.id'))
            ->with(['author', 'categories'])
            ->inRandomOrder()
            ->firstOrFail();
    }

    public function create(StoreQuoteDto $payload): Quote
    {
        $quote = DB::transaction(function () use ($payload): Quote {
            $quote = Quote::query()->create($payload->toArray());

            $quote->categories()->sync($payload->categories);

            return $quote;
        });

        return $quote->load(['author', 'categories']);
    }

    /**
     * Categories are only synced when they were sent: null keeps the existing ones, [] removes them all.
     */
    public function update(Quote $quote, UpdateQuoteDto $payload): Quote
    {
        DB::transaction(function () use ($quote, $payload): void {
            $quote->update($payload->toArray());

            if ($payload->categories !== null) {
                $quote->categories()->sync($payload->categories);
            }
        });

        return $quote->load(['author', 'categories']);
    }

    public function delete(Quote $quote): void
    {
        $quote->delete();
    }

    /**
     * A quote that is already validated keeps its first validator and date.
     */
    public function validate(Quote $quote, User $validator): Quote
    {
        if (! $quote->isValidated()) {
            $quote->markAsValidatedBy($validator);
            $quote->save();
        }

        return $quote;
    }

    public function unvalidate(Quote $quote): void
    {
        $quote->markAsNotValidated();
        $quote->save();
    }
}
