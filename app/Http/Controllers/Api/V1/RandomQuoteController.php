<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Quote\ServeRandomQuote;
use App\Http\Controllers\Controller;
use App\Http\Resources\QuoteResource;
use App\Models\Quote;
use Dedoc\Scramble\Attributes\IgnoreResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class RandomQuoteController extends Controller
{
    public function __construct(
        private readonly ServeRandomQuote $serveRandomQuote
    ) {}

    /**
     * Show a random quote.
     *
     * The quote is picked among the published ones, whose author and categories are approved too, and comes with
     * its author and categories. No token needed. It takes no filters: a `filter` parameter answers 400.
     *
     * Each quote served is counted. When a token is sent, the serve is counted for its user, and otherwise for a guest.
     */
    #[IgnoreResponse(403)]
    public function show(Request $request): QuoteResource
    {
        Gate::authorize('viewRandom', Quote::class);

        $quote = $this->serveRandomQuote->handle($request->user('sanctum'));

        return (new QuoteResource($quote))->includePreviouslyLoadedRelationships();
    }
}
