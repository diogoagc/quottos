<?php

namespace App\Http\Requests\Api\V1\Quote;

use App\Models\Quote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreQuoteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', Quote::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'content' => ['required', 'string'],
            'author_id' => [
                'required',
                'integer',
                'exists:authors,id',
            ],
            'categories' => ['nullable', 'array'],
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
        return $this->only('content', 'author_id');
    }

    /**
     * Categories for relationship syncing
     *
     * Behavior:
     * - missing field → defaults to [] (no categories assigned)
     * - []            → explicitly no categories
     * - [ids]         → assign categories
     *
     * Unlike update, we always return an array because this is a creation flow.
     *
     * @return array<int, mixed>
     */
    public function categories(): array
    {
        return $this->input('categories', []);
    }
}
