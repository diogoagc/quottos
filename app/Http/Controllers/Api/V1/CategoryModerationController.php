<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Moderation\UpdateModerationRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\Category\CategoryService;

final class CategoryModerationController extends Controller
{
    public function __construct(
        private readonly CategoryService $categoryService
    ) {}

    /**
     * Moderate a category.
     *
     * Admins only. Approve the category, or reject it with an optional reason for its owner. Send the `revision` you
     * reviewed: the decision is refused with a 409 if the category was edited since, or if it isn't pending.
     */
    public function update(UpdateModerationRequest $request, Category $category): CategoryResource
    {
        $category = $this->categoryService->moderate($category, $request->user(), $request->payload());

        return new CategoryResource($category);
    }
}
