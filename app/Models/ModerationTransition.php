<?php

namespace App\Models;

use App\Enums\ModerationStatus;
use Database\Factories\ModerationTransitionFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One moderation status change of a quote, author or category, e.g. `pending` → `approved`.
 *
 * The history is append-only: a transition can't be updated or deleted once it is recorded.
 *
 * @property string $id
 * @property string $subject_type
 * @property string $subject_id
 * @property string|null $actor_id
 * @property ModerationStatus|null $from_status
 * @property ModerationStatus $to_status
 * @property string|null $rejection_reason
 * @property Carbon $created_at
 */
#[UseFactory(ModerationTransitionFactory::class)]
final class ModerationTransition extends Model
{
    /** @use HasFactory<ModerationTransitionFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * Transitions are never updated, so they have no `updated_at`.
     */
    public const UPDATED_AT = null;

    /**
     * Keep microseconds, so the transitions of one record replay in order even within a second.
     *
     * @var string
     */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'actor_id',
        'from_status',
        'to_status',
        'rejection_reason',
    ];

    /**
     * Refuse to update or delete a recorded transition.
     */
    protected static function booted(): void
    {
        self::updating(function (): never {
            throw new LogicException('Moderation transitions are immutable.');
        });

        self::deleting(function (): never {
            throw new LogicException('Moderation transitions are immutable.');
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => ModerationStatus::class,
            'to_status' => ModerationStatus::class,
        ];
    }

    /**
     * Get the quote, author or category whose status changed.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the user who changed the status, if any.
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
