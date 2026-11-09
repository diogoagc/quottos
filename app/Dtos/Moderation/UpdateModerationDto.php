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
     * @param  int  $revision  the revision of the record the admin reviewed
     * @param  string|null  $rejectionReason  why the record was rejected; null when it wasn't sent
     */
    public function __construct(
        public ModerationStatus $status,
        public int $revision,
        public ?string $rejectionReason = null,
    ) {}

    /**
     * Build the DTO from validated input.
     *
     * @param  array{status: string, revision: int|string, rejection_reason?: string|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            status: ModerationStatus::from($data['status']),
            revision: (int) $data['revision'],
            rejectionReason: $data['rejection_reason'] ?? null,
        );
    }

    /**
     * The decision, the reviewed revision and the rejection reason.
     *
     * @return array{status: string, revision: int, rejection_reason: string|null}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'revision' => $this->revision,
            'rejection_reason' => $this->rejectionReason,
        ];
    }
}
