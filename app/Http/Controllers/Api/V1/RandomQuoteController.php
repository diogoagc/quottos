<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\QuoteResource;
use App\Models\Quote;
use App\Services\Quote\QuoteService;
use Illuminate\Support\Facades\Gate;

final class RandomQuoteController extends Controller
{
    public function __construct(
        private readonly QuoteService $quoteService
    ) {}

    /**
     * Show a random quote.
     *
     * The quote is picked among the published ones, whose author and categories are approved too, and comes with
     * its author and categories. No token needed. It takes no filters: a `filter` parameter answers 400.
     */
    public function show(): QuoteResource
    {
        Gate::authorize('viewRandom', Quote::class);

        return (new QuoteResource($this->quoteService->random()))
            ->includePreviouslyLoadedRelationships();
    }
}
