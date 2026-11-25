<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Category\IndexCategoryRequest;
use App\Http\Requests\Api\V1\Category\StoreCategoryRequest;
use App\Http\Requests\Api\V1\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\Category\CategoryService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryService $categoryService
    ) {}

    /**
     * List categories.
     *
     * A user gets their own categories, and an admin gets every user's. Use `filter[creator]` to narrow the visible list by owner.
     */
    public function index(IndexCategoryRequest $request): AnonymousResourceCollection
    {
        return CategoryResource::collection(
            $this->categoryService->paginate($request->user(), $request->perPage())
        );
    }

    /**
     * Create a category.
     *
     * An account can own at most 1000 quotes, authors and categories together: past that, creating one answers 409.
     */
    public function store(StoreCategoryRequest $request): CategoryResource
    {
        $category = $this->categoryService->create($request->user(), $request->payload());

        /** @status 201 */
        return new CategoryResource($category);
    }

    /**
     * Show a category.
     *
     * Categories are private: only their owner and admins can see one. Anyone else gets a 404, as if it didn't exist.
     */
    public function show(Category $category): CategoryResource
    {
        Gate::authorize('view', $category);

        return new CategoryResource($category);
    }

    /**
     * Update a category.
     *
     * Only its owner and admins can. The name must be unique among the owner's categories, ignoring case. A new name
     * makes a new revision and sends the category back to pending, until an admin approves it again.
     */
    public function update(UpdateCategoryRequest $request, Category $category): CategoryResource
    {
        $category = $this->categoryService->update($category, $request->payload());

        return new CategoryResource($category);
    }

    /**
     * Delete a category.
     *
     * Only its owner and admins can. The category is deleted permanently. A category that still has quotes can't be
     * deleted: that answers 409.
     */
    public function destroy(Category $category): Response
    {
        Gate::authorize('delete', $category);

        $this->categoryService->delete($category);

        return response()->noContent();
    }
}
