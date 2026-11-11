<?php

namespace App\Actions\Quote;

use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Spatie\QueryBuilder\Exceptions\InvalidFilterQuery;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Pick one published quote at random, and record that it was served to the viewer (null for a guest).
 *
 * - Scope: only published quotes, whose author and categories are approved too, are picked.
 * - Filters: none. Query Builder is given an empty list, so any `filter[…]` answers 400 like an unknown filter.
 * - The author and categories are eager loaded, so the resource can always include them.
 * - A serve is only recorded once a quote was picked: a 400 or a 404 records nothing.
 */
final class ServeRandomQuote
{
    /**
     * @throws ModelNotFoundException<Quote> when no quote is published.
     * @throws InvalidFilterQuery when the request sends a filter.
     */
    public function handle(?User $viewer): Quote
    {
        $quote = QueryBuilder::for(Quote::query()->published())
            ->allowedFilters()
            ->with(['author', 'categories'])
            ->inRandomOrder()
            ->firstOrFail();

        $quote->serves()->create(['user_id' => $viewer?->getKey()]);

        return $quote;
    }
}
