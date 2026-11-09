<?php

namespace App\Http\Requests\Api\V1\Quote;

use App\Enums\ModerationStatus;
use App\Models\Quote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IndexQuoteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Quote::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * These rules check the values. The service's Query Builder checks the filter, sort and include names.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            /** The page to return, starting at 1. */
            'page' => ['sometimes', 'integer', 'min:1'],
            /** The number of quotes per page: 15 by default, 100 at most. */
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'filter' => ['sometimes', 'array'],
            /** Keep the quotes of this author id. */
            'filter.author' => ['sometimes', 'uuid'],
            /** Keep the quotes in this category id. */
            'filter.category' => ['sometimes', 'uuid'],
            /** Keep the quotes created by this user id. */
            'filter.creator' => ['sometimes', 'uuid'],
            /** `1` keeps only your own quotes. Also takes `true`/`false`. */
            'filter.mine' => ['sometimes', 'in:0,1,true,false'],
            /** Keep the quotes with this moderation status: `pending`, `approved` or `rejected`. */
            'filter.status' => ['sometimes', Rule::enum(ModerationStatus::class)],
            /** Keep the quotes whose content contains this text, ignoring case. */
            'filter.search' => ['sometimes', 'string', 'max:255'],
            /** Comma-separated fields to sort by: `created_at`, `content`. Prefix a field with `-` to sort in descending order. Newest first by default. */
            'sort' => ['sometimes', 'string'],
            /** Comma-separated relationships to add to `included`: `author`, `categories`, `creator`. */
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
