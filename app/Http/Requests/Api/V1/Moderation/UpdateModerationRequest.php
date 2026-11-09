<?php

namespace App\Http\Requests\Api\V1\Moderation;

use App\Dtos\Moderation\UpdateModerationDto;
use App\Enums\ModerationStatus;
use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class UpdateModerationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Only admins may moderate. Returns the policy response, so another user's author or category is reported as
     * not found.
     */
    public function authorize(): Response
    {
        return Gate::inspect('moderate', $this->subject());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            /** The decision: `approved` or `rejected`. */
            'status' => ['required', Rule::in([ModerationStatus::Approved->value, ModerationStatus::Rejected->value])],
            /** The `revision` attribute of the version you reviewed. If the content was edited since, the decision is refused with a 409. */
            'revision' => ['required', 'integer', 'min:1'],
            /** Why it was rejected, for its owner. Optional, and only sent with `rejected`. */
            'rejection_reason' => ['nullable', 'string', 'max:1000', 'prohibited_unless:status,rejected'],
        ];
    }

    /**
     * The quote, author or category being moderated.
     */
    private function subject(): Quote|Author|Category
    {
        return $this->route('quote') ?? $this->route('author') ?? $this->route('category');
    }

    /**
     * Validated data for the service layer.
     */
    public function payload(): UpdateModerationDto
    {
        return UpdateModerationDto::fromArray($this->validated());
    }
}
