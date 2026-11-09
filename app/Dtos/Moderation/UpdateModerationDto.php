<?php

namespace App\Dtos\Moderation;

use App\Enums\ModerationStatus;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class UpdateModerationDto implements Arrayable
{
    /**
     * @param  ModerationStatus  $status  the admin's decision: approved or rejected
     * @param  string|null  $rejectionReason  why the record was rejected; null when it wasn't sent
     */
    public function __construct(
        public ModerationStatus $status,
        public ?string $rejectionReason = null,
    ) {}

    /**
     * Build the DTO from validated input.
     *
     * @param  array{status: string, rejection_reason?: string|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            status: ModerationStatus::from($data['status']),
            rejectionReason: $data['rejection_reason'] ?? null,
        );
    }

    /**
     * The decision and its reason.
     *
     * @return array{status: string, rejection_reason: string|null}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'rejection_reason' => $this->rejectionReason,
        ];
    }
}
