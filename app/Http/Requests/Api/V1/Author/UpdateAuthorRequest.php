<?php

namespace App\Http\Requests\Api\V1\Author;

use App\Dtos\Author\UpdateAuthorDto;
use App\Models\Author;
use App\Rules\UniqueNameForOwner;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class UpdateAuthorRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Returns the policy response, so another user's author is reported as not found.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->author());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The name is checked against the owner's other authors, even when an admin renames it.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'sometimes',
                'string',
                'max:255',
                new UniqueNameForOwner(Author::class, $this->author()->created_by, ignore: $this->author()),
            ],
        ];
    }

    /**
     * The author being updated.
     */
    private function author(): Author
    {
        return $this->route('author');
    }

    /**
     * Validated data for the service layer. Fields that weren't sent are null.
     */
    public function payload(): UpdateAuthorDto
    {
        return UpdateAuthorDto::fromArray($this->validated());
    }
}
