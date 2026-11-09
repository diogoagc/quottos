<?php

namespace App\Models;

use App\Enums\ModerationStatus;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\HasModeration;
use App\Observers\ContentAuditObserver;
use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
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
 * @property Carbon|null $deleted_at
 */
#[ObservedBy(ContentAuditObserver::class)]
#[UseFactory(QuoteFactory::class)]
final class Quote extends Model
{
    use HasCreator;

    /** @use HasFactory<QuoteFactory> */
    use HasFactory;

    use HasModeration;
    use HasUuids;
    use SoftDeletes;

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

    /**
     * Get every time the random quote endpoint served the quote.
     *
     * @return HasMany<QuoteServe, $this>
     */
    public function serves(): HasMany
    {
        return $this->hasMany(QuoteServe::class);
    }

    /**
     * Determine whether the quote is published, so anyone may see it (see the `published` scope).
     */
    public function isPublished(): bool
    {
        return self::query()->whereKey($this->getKey())->published()->exists();
    }

    /**
     * Scope published quotes: the quote, its author and every one of its categories are approved.
     *
     * A quote is shown with its author and categories, so it is only public when everything it shows is.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->approved()
            ->whereHas('author', fn (Builder $author): Builder => $author->approved())
            ->whereDoesntHave('categories', fn (Builder $category): Builder => $category->whereNot('status', ModerationStatus::Approved));
    }

    /**
     * Scope the quotes the user may see: an admin sees every quote, and a user their own and the published ones.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $query->where(fn (Builder $query): Builder => $query->ownedBy($user)->orWhere(fn (Builder $query): Builder => $query->published()));
    }
}
