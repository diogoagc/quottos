<?php

namespace App\Services\Author;

use App\Dtos\Author\StoreAuthorDto;
use App\Dtos\Author\UpdateAuthorDto;
use App\Dtos\Moderation\UpdateModerationDto;
use App\Enums\ModerationStatus;
use App\Exceptions\ContentQuotaExceededException;
use App\Exceptions\ModerationConflictException;
use App\Exceptions\ResourceInUseException;
use App\Models\Author;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\QueryBuilder;

final class AuthorService
{
    /**
     * Paginate authors using the request's `filter`, `sort` and `include` query parameters.
     *
     * - Scope: authors are private, so users list only their own, while admins list everyone's.
     * - Filters: `name` (partial match, commas included), `mine` (0/1, the user's authors) and `status` (moderation status).
     * - Sorts: `created_at` and `name`. Newest first by default.
     * - Includes: `quotes` and `creator`. They are eager loaded, so the resource never loads them one author at a time.
     *
     * @return LengthAwarePaginator<int, Author>
     */
    public function paginate(User $user, int $perPage = 15): LengthAwarePaginator
    {
        $authors = Author::query()->when(
            ! $user->isAdmin(),
            fn (Builder $query): Builder => $query->ownedBy($user),
        );

        return QueryBuilder::for($authors)
            ->allowedFilters(
                AllowedFilter::partial('name')->delimiter(''),
                AllowedFilter::callback('mine', function (Builder $query, mixed $value) use ($user): Builder {
                    /** @var Builder<Author> $query */
                    return $query->when(
                        filter_var($value, FILTER_VALIDATE_BOOLEAN),
                        fn (Builder $query): Builder => $query->ownedBy($user),
                    );
                }),
                AllowedFilter::exact('status'),
            )
            ->allowedSorts('created_at', 'name')
            ->defaultSort('-created_at', '-id')
            ->allowedIncludes(
                AllowedInclude::relationship('quotes'),
                AllowedInclude::relationship('creator'),
            )
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Create an author for the owner, the logged-in user (`HasCreator` makes them its creator).
     *
     * The owner's row is locked before their content is counted, so two requests can't both pass the content quota
     * and end above it.
     *
     * @throws ContentQuotaExceededException
     * @throws ValidationException
     */
    public function create(User $owner, StoreAuthorDto $payload): Author
    {
        try {
            return DB::transaction(function () use ($owner, $payload): Author {
                User::query()->whereKey($owner->getKey())->lockForUpdate()->first();

                if ($owner->hasReachedContentQuota()) {
                    throw ContentQuotaExceededException::reached();
                }

                return Author::query()->create($payload->toArray());
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->nameTaken();
        }
    }

    /**
     * A new name sends the author back to pending as a new revision (see `HasModeration`).
     *
     * The row is read again and locked first, so the edit is compared with the stored status and revision even when
     * an admin moderated the author after it was loaded.
     *
     * @throws ValidationException
     */
    public function update(Author $author, UpdateAuthorDto $payload): Author
    {
        try {
            return DB::transaction(function () use ($author, $payload): Author {
                $author = Author::query()->whereKey($author->getKey())->lockForUpdate()->firstOrFail();

                $author->update($payload->toArray());

                return $author;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->nameTaken();
        }
    }

    /**
     * Delete the author permanently. Only deleting an account soft deletes authors.
     *
     * The row is locked before the check, so a quote created in between gets a 409 instead of a foreign key error.
     * Soft deleted quotes count too, since their rows still point to the author.
     *
     * @throws ResourceInUseException
     */
    public function delete(Author $author): void
    {
        DB::transaction(function () use ($author): void {
            Author::query()->whereKey($author->getKey())->lockForUpdate()->first();

            if ($author->quotes()->withTrashed()->exists()) {
                throw ResourceInUseException::stillHas($author, 'quotes');
            }

            $author->forceDelete();
        });
    }

    /**
     * Approve or reject the author as the given admin.
     *
     * The decision is about the revision the admin reviewed, and only a pending author can get one. The row is read
     * again and locked first, so an edit saved in between makes the decision stale instead of approving a name the
     * admin never saw.
     *
     * @throws ModerationConflictException
     */
    public function moderate(Author $author, User $moderator, UpdateModerationDto $payload): Author
    {
        return DB::transaction(function () use ($author, $moderator, $payload): Author {
            $author = Author::query()->whereKey($author->getKey())->lockForUpdate()->firstOrFail();

            if ($author->revision !== $payload->revision) {
                throw ModerationConflictException::staleRevision($author, $payload->revision);
            }

            if (! $author->isPending()) {
                throw ModerationConflictException::notPending($author);
            }

            if ($payload->status === ModerationStatus::Approved) {
                $author->markAsApprovedBy($moderator);
            } else {
                $author->markAsRejectedBy($moderator, $payload->rejectionReason);
            }

            $author->save();

            return $author;
        });
    }

    /**
     * Two requests with the same name can both pass `UniqueNameForOwner` before either one is saved. The second one
     * then hits the `(created_by, lower(name))` unique index, and gets the rule's 422 instead of a 500.
     */
    private function nameTaken(): ValidationException
    {
        return ValidationException::withMessages([
            'name' => __('validation.unique', ['attribute' => 'name']),
        ]);
    }
}
