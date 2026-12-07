<?php

namespace App\Http\Requests\Api\V1\Quote;

use App\Dtos\Quote\StoreQuoteDto;
use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
     * The author and categories must belong to the user creating the quote.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:1000'],
            'author_id' => [
                'required',
                'uuid',
                Rule::exists(Author::class, 'id')->where('created_by', $this->user()->id),
            ],
            'categories' => ['nullable', 'array'],
            'categories.*' => [
                'uuid',
                Rule::exists(Category::class, 'id')->where('created_by', $this->user()->id),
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
