<?php

namespace App\Repositories\Author;

use App\Models\Author;
use Illuminate\Pagination\LengthAwarePaginator;

final class AuthorRepository
{
    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return Author::query()->paginate($perPage);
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
