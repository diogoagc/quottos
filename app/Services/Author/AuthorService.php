<?php

namespace App\Services\Author;

use App\Dtos\Author\StoreAuthorDto;
use App\Dtos\Author\UpdateAuthorDto;
use App\Exceptions\ResourceInUseException;
use App\Models\Author;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\QueryBuilder;

final class AuthorService
{
    /**
     * Paginate authors using the request's `filter`, `sort` and `include` query parameters.
     *
     * - Scope: authors are private, so users list only their own, while admins list everyone's.
     * - Filters: `name` (partial match, commas included), `mine` (0/1, the user's authors) and `validated` (0/1).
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
                AllowedFilter::callback('validated', function (Builder $query, mixed $value): Builder {
                    /** @var Builder<Author> $query */
                    return filter_var($value, FILTER_VALIDATE_BOOLEAN)
                        ? $query->validated()
                        : $query->notValidated();
                }),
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

    public function create(StoreAuthorDto $payload): Author
    {
        return Author::query()->create($payload->toArray());
    }

    public function update(Author $author, UpdateAuthorDto $payload): Author
    {
        $author->update($payload->toArray());

        return $author;
    }

    /**
     * The row is locked before the check, so a quote created in between gets a 409 instead of a foreign key error.
     *
     * @throws ResourceInUseException
     */
    public function delete(Author $author): void
    {
        DB::transaction(function () use ($author): void {
            Author::query()->whereKey($author->getKey())->lockForUpdate()->first();

            if ($author->quotes()->exists()) {
                throw ResourceInUseException::stillHas($author, 'quotes');
            }

            $author->delete();
        });
    }

    /**
     * An author that is already validated keeps its first validator and date.
     */
    public function validate(Author $author, User $validator): Author
    {
        if (! $author->isValidated()) {
            $author->markAsValidatedBy($validator);
            $author->save();
        }

        return $author;
    }

    public function unvalidate(Author $author): void
    {
        $author->markAsNotValidated();
        $author->save();
    }
}
