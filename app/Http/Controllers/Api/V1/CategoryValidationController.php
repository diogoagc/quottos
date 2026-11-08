<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\Category\CategoryService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CategoryValidationController extends Controller
{
    public function __construct(
        private readonly CategoryService $categoryService
    ) {}

    /**
     * Mark the category as validated by the admin.
     */
    public function store(Request $request, Category $category): CategoryResource
    {
        Gate::authorize('validate', $category);

        return new CategoryResource($this->categoryService->validate($category, $request->user()));
    }

    /**
     * Remove the category's validation.
     */
    public function destroy(Category $category): Response
    {
        Gate::authorize('validate', $category);

        $this->categoryService->unvalidate($category);

        return response()->noContent();
    }
}
