<?php

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class VerifyEmailRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * The `signed` middleware already checked that the link comes from a verification email and hasn't expired. The
     * link must also be for the user who sends it, and for their current email address.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return hash_equals((string) $user->getKey(), (string) $this->route('id'))
            && hash_equals(hash('sha256', $user->getEmailForVerification()), (string) $this->route('hash'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Everything the request needs is in the signed URL.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
