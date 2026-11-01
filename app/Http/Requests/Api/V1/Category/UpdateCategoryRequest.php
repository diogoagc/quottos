<?php

namespace App\Http\Requests\Api\V1\Category;

use App\Dtos\Category\UpdateCategoryDto;
use App\Models\Category;
use App\Rules\UniqueNameForOwner;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class UpdateCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Returns the policy response, so another user's category is reported as not found.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->category());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The name is checked against the owner's other categories, even when an admin renames it.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'sometimes',
                'string',
                'max:255',
                new UniqueNameForOwner(Category::class, $this->category()->created_by, ignore: $this->category()),
            ],
        ];
    }

    /**
     * The category being updated.
     */
    private function category(): Category
    {
        return $this->route('category');
    }

    /**
     * Validated data for the service layer. Fields that weren't sent are null.
     */
    public function payload(): UpdateCategoryDto
    {
        return UpdateCategoryDto::fromArray($this->validated());
    }
}
