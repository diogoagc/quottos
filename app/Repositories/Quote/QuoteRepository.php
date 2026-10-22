<?php

namespace App\Repositories\Quote;

use App\Models\Quote;
use Illuminate\Pagination\LengthAwarePaginator;

final class QuoteRepository
{
    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return Quote::query()->paginate($perPage);
    }

    public function find(int $id): ?Quote
    {
        return Quote::query()->find($id);
    }

    public function create(array $data): Quote
    {
        return Quote::query()->create($data);
    }

    public function update(Quote $quote, array $data): Quote
    {
        $quote->update($data);

        return $quote;
    }

    /**
     * @param  list<int>  $categoryIds
     */
    public function syncCategories(Quote $quote, array $categoryIds): void
    {
        $quote->categories()->sync($categoryIds);
    }

    public function delete(Quote $quote): bool
    {
        return $quote->delete();
    }
}
