<?php

namespace App\Http\Requests\Api\V1\Quote;

use App\Dtos\Quote\UpdateQuoteDto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateQuoteRequest extends FormRequest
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
     * Validated data for the service layer. Fields that weren't sent are null.
     */
    public function payload(): UpdateQuoteDto
    {
        return UpdateQuoteDto::fromArray($this->validated());
    }
}
