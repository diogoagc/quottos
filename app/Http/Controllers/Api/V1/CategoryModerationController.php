<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Category\ModerateCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Moderation\UpdateModerationRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;

final class CategoryModerationController extends Controller
{
    public function __construct(
        private readonly ModerateCategory $moderateCategory
    ) {}

    /**
     * Moderate a category.
     *
     * Admins only. Approve the category, or reject it with an optional reason for its owner. Send the `revision` you
     * reviewed: the decision is refused with a 409 if the category was edited since, or if it isn't pending.
     */
    public function update(UpdateModerationRequest $request, Category $category): CategoryResource
    {
        $category = $this->moderateCategory->handle($category, $request->user(), $request->payload());

        return new CategoryResource($category);
    }
}
