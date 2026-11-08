<?php

namespace App\Http\Requests\Api\V1\Quote;

use App\Models\Quote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class RandomQuoteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * The endpoint is public, so the request may come from a guest and asks the Gate instead of `$this->user()`.
     */
    public function authorize(): bool
    {
        return Gate::allows('viewRandom', Quote::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * These rules check the values. The service's Query Builder checks the filter names.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'filter' => ['sometimes', 'array'],
            /** Pick the quote among the quotes in this category id. */
            'filter.category' => ['sometimes', 'uuid'],
        ];
    }
}
