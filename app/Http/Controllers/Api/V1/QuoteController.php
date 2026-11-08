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

    public function index(IndexQuoteRequest $request): AnonymousResourceCollection
    {
        return QuoteResource::collection(
            $this->quoteService->paginate($request->user(), $request->perPage())
        );
    }

    public function store(StoreQuoteRequest $request): QuoteResource
    {
        $quote = $this->quoteService->create($request->payload());

        return new QuoteResource($quote);
    }

    public function show(Quote $quote): QuoteResource
    {
        Gate::authorize('view', $quote);

        return new QuoteResource($quote);
    }

    public function update(UpdateQuoteRequest $request, Quote $quote): QuoteResource
    {
        $quote = $this->quoteService->update($quote, $request->payload());

        return new QuoteResource($quote);
    }

    public function destroy(Quote $quote): Response
    {
        Gate::authorize('delete', $quote);

        $this->quoteService->delete($quote);

        return response()->noContent();
    }
}
