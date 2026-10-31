<?php

namespace App\Http\Requests\Api\V1\Quote;

use App\Dtos\Quote\StoreQuoteDto;
use App\Models\Quote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreQuoteRequest extends FormRequest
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
     * Validated data for the service layer.
     */
    public function payload(): StoreQuoteDto
    {
        return StoreQuoteDto::fromArray($this->validated());
    }
}
