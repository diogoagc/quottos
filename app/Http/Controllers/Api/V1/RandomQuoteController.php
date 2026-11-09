<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Quote\RandomQuoteRequest;
use App\Http\Resources\QuoteResource;
use App\Services\Quote\QuoteService;

final class RandomQuoteController extends Controller
{
    public function __construct(
        private readonly QuoteService $quoteService
    ) {}

    /**
     * Show a random quote.
     *
     * The quote is picked among the published ones, whose author and categories are approved too, and comes with
     * its author and categories. `filter[category]` picks it from one category. No token needed.
     */
    public function show(RandomQuoteRequest $request): QuoteResource
    {
        return (new QuoteResource($this->quoteService->random()))
            ->includePreviouslyLoadedRelationships();
    }
}
