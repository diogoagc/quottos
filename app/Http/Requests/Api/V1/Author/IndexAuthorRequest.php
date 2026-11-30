<?php

namespace App\Http\Requests\Api\V1\Author;

use App\Enums\ModerationStatus;
use App\Models\Author;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IndexAuthorRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Author::class);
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
            /** The number of authors per page: 15 by default, 100 at most. */
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'filter' => ['sometimes', 'array'],
            /** Keep the authors whose name contains this text, ignoring case. */
            'filter.name' => ['sometimes', 'string', 'max:255'],
            /** Keep the authors belonging to this creator's UUID. */
            'filter.creator' => ['sometimes', 'uuid'],
            /** `1` keeps only your own authors (useful for admins). Also takes `true`/`false`. */
            'filter.mine' => ['sometimes', 'in:0,1,true,false'],
            /** Keep the authors with this moderation status: `pending`, `approved` or `rejected`. */
            'filter.status' => ['sometimes', Rule::enum(ModerationStatus::class)],
            /** Comma-separated fields to sort by: `created_at`, `name`. Prefix a field with `-` to sort in descending order. Newest first by default. */
            'sort' => ['sometimes', 'string'],
            /** Comma-separated relationships to add to `included`: `quotes`, `creator`. */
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
