<?php

namespace App\Models;

use App\Enums\ModerationStatus;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\HasModeration;
use App\Models\Concerns\HasUniqueSlug;
use App\Observers\ContentAuditObserver;
use Database\Factories\AuthorFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $created_by
 * @property string|null $moderated_by
 * @property string $name
 * @property string $slug
 * @property ModerationStatus $status
 * @property int $revision
 * @property string|null $rejection_reason
 * @property Carbon|null $moderated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[ObservedBy(ContentAuditObserver::class)]
#[UseFactory(AuthorFactory::class)]
final class Author extends Model
{
    use HasCreator;

    /** @use HasFactory<AuthorFactory> */
    use HasFactory;

    use HasModeration;
    use HasUniqueSlug;
    use HasUuids;
    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
    ];

    /**
     * @return HasMany<Quote, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * Each user owns their authors, so a slug only has to be unique per creator.
     *
     * @return list<string>
     */
    protected static function slugScopeColumns(): array
    {
        return ['created_by'];
    }
}
