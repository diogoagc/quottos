<?php

namespace App\Http\Requests\Api\V1\User;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class IndexUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', User::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * These rules check the values. The service's Query Builder checks the filter and sort names.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            /** The page to return, starting at 1. */
            'page' => ['sometimes', 'integer', 'min:1'],
            /** The number of users per page: 15 by default, 100 at most. */
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'filter' => ['sometimes', 'array'],
            /** Keep the users whose name contains this text, ignoring case. */
            'filter.name' => ['sometimes', 'string', 'max:255'],
            /** Keep the users whose email contains this text, ignoring case. */
            'filter.email' => ['sometimes', 'string', 'max:255'],
            /** `1` keeps the admins, `0` the regular users. Also takes `true`/`false`. */
            'filter.admin' => ['sometimes', 'in:0,1,true,false'],
            /** Comma-separated fields to sort by: `created_at`, `name`, `email`. Prefix a field with `-` to sort in descending order. Newest first by default. */
            'sort' => ['sometimes', 'string'],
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
