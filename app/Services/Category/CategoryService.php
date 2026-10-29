<?php

namespace App\Services\Category;

use App\Exceptions\ResourceInUseException;
use App\Models\Category;
use App\Repositories\Category\CategoryRepository;
use Illuminate\Pagination\LengthAwarePaginator;

final class CategoryService
{
    public function __construct(
        protected CategoryRepository $categoryRepository
    ) {}

    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return $this->categoryRepository->paginate($perPage);
    }

    public function create(array $data): Category
    {
        return $this->categoryRepository->create($data);
    }

    public function update(Category $category, array $data): Category
    {
        return $this->categoryRepository->update($category, $data);
    }

    /**
     * @throws ResourceInUseException
     */
    public function delete(Category $category): void
    {
        if ($this->categoryRepository->hasQuotes($category)) {
            throw ResourceInUseException::stillHas($category, 'quotes');
        }

        $this->categoryRepository->delete($category);
    }
}
