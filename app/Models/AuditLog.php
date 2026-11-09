<?php

namespace App\Models;

use Database\Factories\AuditLogFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * One important action in the application, e.g. `quote.approved` or `user.promoted`, and who did it.
 *
 * The log is written by `ContentAuditObserver` and `UserAuditObserver`, and is append-only: an entry can't be
 * updated or deleted once it is recorded. There is no endpoint to read it.
 *
 * @property string $id
 * @property string|null $actor_id
 * @property string $event
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed>|null $properties
 * @property Carbon $created_at
 */
#[UseFactory(AuditLogFactory::class)]
final class AuditLog extends Model
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * Entries are never updated, so they have no `updated_at`.
     */
    public const UPDATED_AT = null;

    /**
     * Keep microseconds, so the entries of one request stay in order.
     *
     * @var string
     */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'actor_id',
        'event',
        'properties',
    ];

    /**
     * Record an action on the subject, credited to the logged-in user, if any.
     *
     * @param  array<string, mixed>  $properties  a little structured context: names and statuses, never secrets
     */
    public static function record(string $event, Model $subject, array $properties = []): self
    {
        $entry = new self([
            'actor_id' => Auth::id(),
            'event' => $event,
            'properties' => $properties === [] ? null : $properties,
        ]);

        $entry->subject()->associate($subject);
        $entry->save();

        return $entry;
    }

    /**
     * Refuse to update or delete a recorded entry.
     */
    protected static function booted(): void
    {
        self::updating(function (): never {
            throw new LogicException('Audit logs are append-only.');
        });

        self::deleting(function (): never {
            throw new LogicException('Audit logs are append-only.');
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
            'properties' => 'array',
        ];
    }

    /**
     * Get the user who acted, if any.
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Get the record the action was about.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
