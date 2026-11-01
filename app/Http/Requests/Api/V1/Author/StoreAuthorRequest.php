<?php

namespace App\Http\Requests\Api\V1\Author;

use App\Dtos\Author\StoreAuthorDto;
use App\Models\Author;
use App\Rules\UniqueNameForOwner;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreAuthorRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', Author::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                new UniqueNameForOwner(Author::class, $this->user()->id),
            ],
        ];
    }

    /**
     * Validated data for the service layer.
     */
    public function payload(): StoreAuthorDto
    {
        return StoreAuthorDto::fromArray($this->validated());
    }
}
