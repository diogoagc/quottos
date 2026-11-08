<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\QuoteResource;
use App\Models\Quote;
use App\Services\Quote\QuoteService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class QuoteValidationController extends Controller
{
    public function __construct(
        private readonly QuoteService $quoteService
    ) {}

    /**
     * Mark the quote as validated by the admin.
     */
    public function store(Request $request, Quote $quote): QuoteResource
    {
        Gate::authorize('validate', $quote);

        return new QuoteResource($this->quoteService->validate($quote, $request->user()));
    }

    /**
     * Remove the quote's validation.
     */
    public function destroy(Quote $quote): Response
    {
        Gate::authorize('validate', $quote);

        $this->quoteService->unvalidate($quote);

        return response()->noContent();
    }
}
