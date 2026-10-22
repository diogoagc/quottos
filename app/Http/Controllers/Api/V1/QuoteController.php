<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Quote\StoreQuoteRequest;
use App\Http\Requests\Api\V1\Quote\UpdateQuoteRequest;
use App\Http\Resources\QuoteResource;
use App\Models\Quote;
use App\Services\Quote\QuoteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class QuoteController extends Controller
{
    public function __construct(
        protected QuoteService $quoteService
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Quote::class);

        return QuoteResource::collection(
            $this->quoteService->paginate($request->integer('per_page', 15))
        );
    }

    public function store(StoreQuoteRequest $request)
    {
        $quote = $this->quoteService->create($request->payload(), $request->categories());

        return new QuoteResource($quote);
    }

    public function show(Quote $quote)
    {
        Gate::authorize('view', $quote);

        return new QuoteResource($quote);
    }

    public function update(UpdateQuoteRequest $request, Quote $quote)
    {
        $quote = $this->quoteService->update($quote, $request->payload(), $request->categories());

        return new QuoteResource($quote);
    }

    public function destroy(Quote $quote)
    {
        Gate::authorize('delete', $quote);

        $this->quoteService->delete($quote);

        return response()->noContent();
    }
}
