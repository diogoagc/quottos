<?php

namespace App\Http\Requests\Api\V1\Category;

use App\Dtos\Category\StoreCategoryDto;
use App\Models\Category;
use App\Rules\UniqueNameForOwner;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', Category::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                new UniqueNameForOwner(Category::class, $this->user()->id),
            ],
        ];
    }

    /**
     * Validated data for the service layer.
     */
    public function payload(): StoreCategoryDto
    {
        return StoreCategoryDto::fromArray($this->validated());
    }
}
