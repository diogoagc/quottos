<?php

namespace App\Http\Requests\Api\V1\Quote;

use App\Dtos\Quote\UpdateQuoteDto;
use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class UpdateQuoteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Returns the policy response, so a quote the user may not see is reported as not found.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->quote());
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
        return [
            'content' => ['sometimes', 'string', 'max:1000'],
            'author_id' => [
                'sometimes',
                'uuid',
                Rule::exists(Author::class, 'id')->where('created_by', $this->quote()->created_by),
            ],
            'categories' => ['sometimes', 'array'],
            'categories.*' => [
                'uuid',
                Rule::exists(Category::class, 'id')->where('created_by', $this->quote()->created_by),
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
