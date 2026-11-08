<?php

namespace App\Http\Requests\Api\V1\User;

use App\Dtos\User\UpdateUserDto;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class UpdateUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->userBeingUpdated());
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class, 'email')->ignore($this->userBeingUpdated()),
            ],
            'is_admin' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The user being updated. `user()` already returns the admin sending the request.
     */
    private function userBeingUpdated(): User
    {
        return $this->route('user');
    }

    /**
     * Validated data for the service layer. Fields that weren't sent are null.
     */
    public function payload(): UpdateUserDto
    {
        return UpdateUserDto::fromArray($this->validated());
    }
}
