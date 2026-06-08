<?php

namespace App\Http\Requests\Api\V1\Quote;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateQuoteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('quote'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'content' => ['sometimes', 'string'],
            'author_id' => [
                'sometimes',
                'integer',
                'exists:authors,id',
            ],
            'categories' => ['sometimes', 'array'],
            'categories.*' => [
                'integer',
                'exists:categories,id',
            ],
        ];
    }

    /**
     * Payload for persistence (DB columns only)
     *
     * This explicitly controls what goes into the database.
     * Prevents accidental fields (like relationships) from leaking into queries.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->only(
            'content',
            'author_id'
        );
    }

    /**
     * Categories for relationship syncing
     *
     * Behavior:
     * - null  → field not sent → do nothing (keep existing categories)
     * - []    → empty array → remove all categories
     * - [ids] → sync with provided categories
     *
     * This distinction is critical for clean API behavior.
     *
     * @return array<int, mixed>|null
     */
    public function categories(): ?array
    {
        return $this->has('categories')
            ? $this->input('categories')
            : null;
    }
}
