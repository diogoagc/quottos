<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Dtos\User\UpdateUserDto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateProfileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Every user may change their own name. The admin flag isn't among the rules,
     * so it never reaches the payload.
     */
    public function authorize(): bool
    {
        return true;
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
        ];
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
