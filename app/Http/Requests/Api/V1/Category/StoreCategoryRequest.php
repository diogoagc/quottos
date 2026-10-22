<?php

namespace App\Http\Requests\Api\V1\Category;

use App\Models\Category;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCategoryRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Payload for persistence (DB columns only)
     *
     * This explicitly controls what goes into the database.
     * Keeps the service/repository layer clean and predictable.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->only('name');
    }
}
