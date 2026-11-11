<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Quote\ModerateQuote;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Moderation\UpdateModerationRequest;
use App\Http\Resources\QuoteResource;
use App\Models\Quote;

final class QuoteModerationController extends Controller
{
    public function __construct(
        private readonly ModerateQuote $moderateQuote
    ) {}

    /**
     * Moderate a quote.
     *
     * Admins only. Approve the quote, or reject it with an optional reason for its owner. Send the `revision` you
     * reviewed: the decision is refused with a 409 if the quote was edited since, or if it isn't pending.
     */
    public function update(UpdateModerationRequest $request, Quote $quote): QuoteResource
    {
        $quote = $this->moderateQuote->handle($quote, $request->user(), $request->payload());

        return new QuoteResource($quote);
    }
}
