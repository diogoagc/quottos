<?php

namespace App\Models;

use App\Enums\ModerationStatus;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\HasModeration;
use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $author_id
 * @property string|null $created_by
 * @property string|null $moderated_by
 * @property string $content
 * @property ModerationStatus $status
 * @property int $revision
 * @property string|null $rejection_reason
 * @property Carbon|null $moderated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[UseFactory(QuoteFactory::class)]
final class Quote extends Model
{
    use HasCreator;

    /** @use HasFactory<QuoteFactory> */
    use HasFactory;

    use HasModeration;
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'content',
        'author_id',
    ];

    /**
     * @return BelongsTo<Author, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    /**
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }
}
