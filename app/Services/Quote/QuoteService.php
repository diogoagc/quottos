<?php

namespace App\Services\Quote;

use App\Models\Quote;
use App\Repositories\Quote\QuoteRepository;
use Illuminate\Pagination\LengthAwarePaginator;

final class QuoteService
{
    public function __construct(
        protected QuoteRepository $quoteRepository
    ) {
    }

    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return $this->quoteRepository->paginate($perPage);
    }

    public function create(array $data): Quote
    {
        return $this->quoteRepository->create($data);
    }

    public function update(Quote $quote, array $data): Quote
    {
        return $this->quoteRepository->update($quote, $data);
    }

    public function delete(Quote $quote): void
    {
        $this->quoteRepository->delete($quote);
    }
}