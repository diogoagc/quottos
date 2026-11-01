<?php

namespace App\Services\Category;

use App\Dtos\Category\StoreCategoryDto;
use App\Dtos\Category\UpdateCategoryDto;
use App\Exceptions\ResourceInUseException;
use App\Models\Category;
use App\Models\User;
use App\Repositories\Category\CategoryRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class CategoryService
{
    public function __construct(
        private readonly CategoryRepository $categoryRepository
    ) {}

    /**
     * Categories are private: users list only their own, while admins list everyone's.
     *
     * @return LengthAwarePaginator<int, Category>
     */
    public function paginate(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return $this->categoryRepository->paginate($perPage, ownedBy: $user->isAdmin() ? null : $user);
    }

    public function create(StoreCategoryDto $payload): Category
    {
        return $this->categoryRepository->create($payload->toArray());
    }

    public function update(Category $category, UpdateCategoryDto $payload): Category
    {
        return $this->categoryRepository->update($category, $payload->toArray());
    }

    /**
     * The row is locked before the check, so a quote tagged in between gets a 409 instead of a foreign key error.
     *
     * @throws ResourceInUseException
     */
    public function delete(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            $this->categoryRepository->lockForUpdate($category);

            if ($this->categoryRepository->hasQuotes($category)) {
                throw ResourceInUseException::stillHas($category, 'quotes');
            }

            $this->categoryRepository->delete($category);
        });
    }
}
