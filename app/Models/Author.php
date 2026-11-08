<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use App\Models\Concerns\HasUniqueSlug;
use App\Models\Concerns\HasValidator;
use Database\Factories\AuthorFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $created_by
 * @property string|null $validated_by
 * @property string $name
 * @property string $slug
 * @property Carbon|null $validated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[UseFactory(AuthorFactory::class)]
final class Author extends Model
{
    use HasCreator;

    /** @use HasFactory<AuthorFactory> */
    use HasFactory;

    use HasUniqueSlug;
    use HasUuids;
    use HasValidator;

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
