<?php

namespace App\Repositories\Category;

use App\Models\Category;
use Illuminate\Pagination\LengthAwarePaginator;

final class CategoryRepository
{
    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return Category::query()->paginate($perPage);
    }

    public function find(int $id): ?Category
    {
        return Category::query()->find($id);
    }

    public function create(array $data): Category
    {
        return Category::query()->create($data);
    }

    public function update(Category $category, array $data): Category
    {
        $category->update($data);

        return $category;
    }

    /**
     * Lock the category's row until the transaction ends, so no quote can be attached to it in the meantime.
     */
    public function lockForUpdate(Category $category): void
    {
        Category::query()->whereKey($category->getKey())->lockForUpdate()->first();
    }

    public function hasQuotes(Category $category): bool
    {
        return $category->quotes()->exists();
    }

    public function delete(Category $category): bool
    {
        return $category->delete();
    }
}
