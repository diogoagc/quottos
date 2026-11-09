<?php

namespace App\Models;

use Database\Factories\ApiRequestLogFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One request to the API, for usage statistics: who made it, which endpoint answered, how and how fast.
 *
 * Written by the `LogApiRequests` middleware. There is no endpoint to read it.
 *
 * @property string $id
 * @property string|null $user_id
 * @property string $method
 * @property string|null $route_name
 * @property string|null $route_pattern
 * @property int $status_code
 * @property int $duration_ms
 * @property Carbon $created_at
 */
#[UseFactory(ApiRequestLogFactory::class)]
final class ApiRequestLog extends Model
{
    /** @use HasFactory<ApiRequestLogFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * Requests are logged once, so they have no `updated_at`.
     */
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'method',
        'route_name',
        'route_pattern',
        'status_code',
        'duration_ms',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    /**
     * Get the user who made the request, if it had a valid token.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Determine whether the API answered the request successfully, with a status below 400.
     */
    public function wasSuccessful(): bool
    {
        return $this->status_code < 400;
    }
}
