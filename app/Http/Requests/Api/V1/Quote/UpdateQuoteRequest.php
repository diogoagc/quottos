<?php

namespace App\Http\Requests\Api\V1\Quote;

use App\Dtos\Quote\UpdateQuoteDto;
use App\Models\Quote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateQuoteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->quote());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The author and categories must belong to the quote's creator, even when an admin edits the quote.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $ownerId = $this->quote()->created_by;

        return [
            'content' => ['sometimes', 'string'],
            'author_id' => [
                'sometimes',
                'integer',
                Rule::exists('authors', 'id')->where('created_by', $ownerId),
            ],
            'categories' => ['sometimes', 'array'],
            'categories.*' => [
                'integer',
                Rule::exists('categories', 'id')->where('created_by', $ownerId),
            ],
        ];
    }

    /**
     * The quote being updated.
     */
    private function quote(): Quote
    {
        return $this->route('quote');
    }

    /**
     * Validated data for the service layer. Fields that weren't sent are null.
     */
    public function payload(): UpdateQuoteDto
    {
        return UpdateQuoteDto::fromArray($this->validated());
    }
}
