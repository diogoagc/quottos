<?php

namespace App\Services\Quote;

use App\Dtos\Quote\StoreQuoteDto;
use App\Dtos\Quote\UpdateQuoteDto;
use App\Exceptions\ContentQuotaExceededException;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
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
     * - Scope: users list their own quotes and the published ones, and admins every quote. `filter[mine]` narrows to the user's own.
     * - Filters: `author`, `category` and `creator` (ids), `mine` (0/1, the user's quotes), `status` (moderation status), and `search` (partial match on the content, commas included).
     * - Sorts: `created_at` and `content`. Newest first by default.
     * - Includes: `author`, `categories` and `creator`. They are eager loaded, so the resource never loads them one quote at a time.
     *
     * @return LengthAwarePaginator<int, Quote>
     */
    public function paginate(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return QueryBuilder::for(Quote::query()->visibleTo($user))
            ->allowedFilters(
                AllowedFilter::exact('author', 'author_id'),
                AllowedFilter::exact('category', 'categories.id'),
                AllowedFilter::exact('creator', 'created_by'),
                AllowedFilter::callback('mine', function (Builder $query, mixed $value) use ($user): Builder {
                    /** @var Builder<Quote> $query */
                    return $query->when(
                        filter_var($value, FILTER_VALIDATE_BOOLEAN),
                        fn (Builder $query): Builder => $query->ownedBy($user),
                    );
                }),
                AllowedFilter::exact('status'),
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
     * Create a quote for the owner, the logged-in user (`HasCreator` makes them its creator).
     *
     * The owner's row is locked before their content is counted, so two requests can't both pass the content quota
     * and end above it.
     *
     * @throws ContentQuotaExceededException
     */
    public function create(User $owner, StoreQuoteDto $payload): Quote
    {
        $quote = DB::transaction(function () use ($owner, $payload): Quote {
            User::query()->whereKey($owner->getKey())->lockForUpdate()->first();

            if ($owner->hasReachedContentQuota()) {
                throw ContentQuotaExceededException::reached();
            }

            $quote = Quote::query()->create($payload->toArray());

            $quote->categories()->sync($payload->categories);

            return $quote;
        });

        return $quote->load(['author', 'categories']);
    }

    /**
     * Categories are only synced when they were sent: null keeps the existing ones, [] removes them all.
     *
     * A new content or author sends the quote back to pending as a new revision (see `HasModeration`), and so does
     * a change of categories. The row is read again and locked first, so the edit is compared with the stored status
     * and revision even when an admin moderated the quote after it was loaded.
     */
    public function update(Quote $quote, UpdateQuoteDto $payload): Quote
    {
        $quote = DB::transaction(function () use ($quote, $payload): Quote {
            $quote = Quote::query()->whereKey($quote->getKey())->lockForUpdate()->firstOrFail();

            $quote->fill($payload->toArray());

            if ($payload->categories !== null) {
                $changes = $quote->categories()->sync($payload->categories);

                if ($changes['attached'] !== [] || $changes['detached'] !== []) {
                    $quote->markAsEdited();
                }
            }

            $quote->save();

            return $quote;
        });

        return $quote->load(['author', 'categories']);
    }

    /**
     * Delete the quote permanently, with its category links. Only deleting an account soft deletes quotes.
     */
    public function delete(Quote $quote): void
    {
        $quote->forceDelete();
    }
}
