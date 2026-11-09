<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\QuoteResource;
use App\Models\Quote;
use App\Services\Quote\QuoteService;
use Illuminate\Http\Request;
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
     *
     * Each quote served is counted, for the user of the token sent if any. The endpoint needs no token, so the user is
     * resolved through the Sanctum guard.
     */
    public function show(Request $request): QuoteResource
    {
        Gate::authorize('viewRandom', Quote::class);

        $quote = $this->quoteService->random($request->user('sanctum'));

        return (new QuoteResource($quote))->includePreviouslyLoadedRelationships();
    }
}
