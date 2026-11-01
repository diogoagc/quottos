<?php

namespace App\Repositories\Author;

use App\Models\Author;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\QueryBuilder;

final class AuthorRepository
{
    /**
     * Paginate authors using the request's `filter`, `sort` and `include` query parameters.
     *
     * - Scope: only the authors of `$ownedBy`, or every author when it's null.
     * - Filters: `name` (partial match, commas included), `mine` and `validated` (0/1).
     * - Sorts: `created_at` and `name`. Newest first by default.
     * - Includes: `quotes` and `creator`. They are eager loaded, so the resource never loads them one author at a time.
     *
     * @return LengthAwarePaginator<int, Author>
     */
    public function paginate(int $perPage = 15, ?User $ownedBy = null): LengthAwarePaginator
    {
        $authors = Author::query()->when(
            $ownedBy,
            fn (Builder $query, User $owner): Builder => $query->ownedBy($owner),
        );

        return QueryBuilder::for($authors)
            ->allowedFilters(
                AllowedFilter::partial('name')->delimiter(''),
                AllowedFilter::callback('mine', fn (Builder $query, mixed $value): Builder => $query->when(
                    filter_var($value, FILTER_VALIDATE_BOOLEAN),
                    fn (Builder $query): Builder => $query->ownedBy(auth()->user()),
                )),
                AllowedFilter::callback('validated', fn (Builder $query, mixed $value): Builder => filter_var($value, FILTER_VALIDATE_BOOLEAN)
                    ? $query->validated()
                    : $query->notValidated()),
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

    public function find(int $id): ?Author
    {
        return Author::query()->find($id);
    }

    public function create(array $data): Author
    {
        return Author::query()->create($data);
    }

    public function update(Author $author, array $data): Author
    {
        $author->update($data);

        return $author;
    }

    /**
     * Lock the author's row until the transaction ends, so no quote can point to it in the meantime.
     */
    public function lockForUpdate(Author $author): void
    {
        Author::query()->whereKey($author->getKey())->lockForUpdate()->first();
    }

    public function hasQuotes(Author $author): bool
    {
        return $author->quotes()->exists();
    }

    public function delete(Author $author): bool
    {
        return $author->delete();
    }
}
