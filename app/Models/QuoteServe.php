<?php

namespace App\Models;

use Database\Factories\QuoteServeFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One time the random quote endpoint served a quote, to a user or a guest.
 *
 * The quote is null once it has been deleted permanently, so the serve still counts in totals over time.
 *
 * @property string $id
 * @property string|null $quote_id
 * @property string|null $user_id
 * @property Carbon $created_at
 */
#[UseFactory(QuoteServeFactory::class)]
final class QuoteServe extends Model
{
    /** @use HasFactory<QuoteServeFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * Serves are recorded once, so they have no `updated_at`.
     */
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
    ];

    /**
     * Get the quote that was served, unless it has been deleted since.
     *
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class)->withTrashed();
    }

    /**
     * Get the user it was served to, or null for a guest.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
