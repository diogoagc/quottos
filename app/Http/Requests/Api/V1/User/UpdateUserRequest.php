<?php

namespace App\Http\Requests\Api\V1\User;

use App\Dtos\User\UpdateUserDto;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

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
     * Get the validation rules that apply to the request.
     *
     * The email of an account never changes, so sending one is refused instead of silently ignored.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['prohibited'],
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
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.prohibited' => 'The email of an account can\'t be changed.',
        ];
    }

    /**
     * Validated data for the service layer. Fields that weren't sent are null.
     */
    public function payload(): UpdateUserDto
    {
        return UpdateUserDto::fromArray($this->validated());
    }
}
