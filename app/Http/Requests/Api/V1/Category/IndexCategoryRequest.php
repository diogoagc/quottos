<?php

namespace App\Http\Requests\Api\V1\Category;

use App\Models\Category;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class IndexCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Category::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * These rules check the values. The repository's Query Builder checks the filter, sort and include names.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'filter' => ['sometimes', 'array'],
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.mine' => ['sometimes', 'in:0,1,true,false'],
            'filter.validated' => ['sometimes', 'in:0,1,true,false'],
            'sort' => ['sometimes', 'string'],
            'include' => ['sometimes', 'string'],
        ];
    }

    /**
     * Number of items per page
     *
     * Defaults to 15 when the client does not send per_page.
     */
    public function perPage(): int
    {
        return $this->integer('per_page', 15);
    }
}
