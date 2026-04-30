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

    public function delete(Author $author): bool
    {
        return $author->delete();
    }
}
