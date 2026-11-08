<?php

namespace App\Services\Quote;

use App\Dtos\Quote\StoreQuoteDto;
use App\Dtos\Quote\UpdateQuoteDto;
use App\Models\Quote;
use App\Models\User;
use App\Repositories\Quote\QuoteRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class QuoteService
{
    public function __construct(
        private readonly QuoteRepository $quoteRepository
    ) {}

    /**
     * Quotes are public: everyone lists every quote, and `filter[mine]` narrows to the user's own.
     *
     * @return LengthAwarePaginator<int, Quote>
     */
    public function paginate(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return $this->quoteRepository->paginate($user, $perPage);
    }

    public function create(StoreQuoteDto $payload): Quote
    {
        $quote = DB::transaction(function () use ($payload): Quote {
            $quote = $this->quoteRepository->create($payload->toArray());

            $this->quoteRepository->syncCategories($quote, $payload->categories);

            return $quote;
        });

        return $this->quoteRepository->loadRelations($quote, ['author', 'categories']);
    }

    /**
     * Categories are only synced when they were sent: null keeps the existing ones, [] removes them all.
     */
    public function update(Quote $quote, UpdateQuoteDto $payload): Quote
    {
        $quote = DB::transaction(function () use ($quote, $payload): Quote {
            $quote = $this->quoteRepository->update($quote, $payload->toArray());

            if ($payload->categories !== null) {
                $this->quoteRepository->syncCategories($quote, $payload->categories);
            }

            return $quote;
        });

        return $this->quoteRepository->loadRelations($quote, ['author', 'categories']);
    }

    public function delete(Quote $quote): void
    {
        $this->quoteRepository->delete($quote);
    }
}
