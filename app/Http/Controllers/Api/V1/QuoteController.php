<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Quote\IndexQuoteRequest;
use App\Http\Requests\Api\V1\Quote\StoreQuoteRequest;
use App\Http\Requests\Api\V1\Quote\UpdateQuoteRequest;
use App\Http\Resources\QuoteResource;
use App\Models\Quote;
use App\Services\Quote\QuoteService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class QuoteController extends Controller
{
    public function __construct(
        private readonly QuoteService $quoteService
    ) {}

    /**
     * List quotes.
     *
     * A user gets their own quotes, whatever their status, and the published quotes of other users: approved, with
     * an approved author and approved categories. An admin gets every quote. `filter[mine]=1` keeps only the user's own.
     */
    public function index(IndexQuoteRequest $request): AnonymousResourceCollection
    {
        return QuoteResource::collection(
            $this->quoteService->paginate($request->user(), $request->perPage())
        );
    }

    /**
     * Create a quote.
     *
     * The author and the categories must belong to the user. An account can own at most 1000 quotes, authors and
     * categories together: past that, creating one answers 409.
     */
    public function store(StoreQuoteRequest $request): QuoteResource
    {
        $quote = $this->quoteService->create($request->user(), $request->payload());

        /** @status 201 */
        return new QuoteResource($quote);
    }

    /**
     * Show a quote.
     *
     * A user can see their own quotes and the published ones. Any other quote answers 404, as if it didn't exist.
     */
    public function show(Quote $quote): QuoteResource
    {
        Gate::authorize('view', $quote);

        return new QuoteResource($quote);
    }

    /**
     * Update a quote.
     *
     * Only its owner and admins can. Another user's published quote answers 403, and any other quote 404. The author
     * and the categories must belong to the quote's owner. Sending `categories` replaces them all, `[]` removes them,
     * and leaving it out keeps them. A new content, author or set of categories makes a new revision and sends the
     * quote back to pending, so it stops being public until an admin approves it again.
     */
    public function update(UpdateQuoteRequest $request, Quote $quote): QuoteResource
    {
        $quote = $this->quoteService->update($quote, $request->payload());

        return new QuoteResource($quote);
    }

    /**
     * Delete a quote.
     *
     * Only its owner and admins can. The quote is deleted permanently. Another user's published quote answers 403,
     * and any other quote 404.
     */
    public function destroy(Quote $quote): Response
    {
        Gate::authorize('delete', $quote);

        $this->quoteService->delete($quote);

        return response()->noContent();
    }
}
