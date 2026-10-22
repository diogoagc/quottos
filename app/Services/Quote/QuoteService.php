<?php

namespace App\Services\Quote;

use App\Models\Quote;
use App\Repositories\Quote\QuoteRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class QuoteService
{
    public function __construct(
        protected QuoteRepository $quoteRepository
    ) {}

    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return $this->quoteRepository->paginate($perPage);
    }

    /**
     * @param  list<int>  $categoryIds
     */
    public function create(array $data, array $categoryIds = []): Quote
    {
        $quote = DB::transaction(function () use ($data, $categoryIds): Quote {
            $quote = $this->quoteRepository->create($data);

            $this->quoteRepository->syncCategories($quote, $categoryIds);

            return $quote;
        });

        return $quote->load(['author', 'categories']);
    }

    /**
     * @param  list<int>|null  $categoryIds  null keeps the existing categories, [] removes them all
     */
    public function update(Quote $quote, array $data, ?array $categoryIds = null): Quote
    {
        $quote = DB::transaction(function () use ($quote, $data, $categoryIds): Quote {
            $quote = $this->quoteRepository->update($quote, $data);

            if ($categoryIds !== null) {
                $this->quoteRepository->syncCategories($quote, $categoryIds);
            }

            return $quote;
        });

        return $quote->load(['author', 'categories']);
    }

    public function delete(Quote $quote): void
    {
        $this->quoteRepository->delete($quote);
    }
}
