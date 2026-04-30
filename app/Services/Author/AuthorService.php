<?php

namespace App\Services\Author;

use App\Models\Author;
use App\Repositories\Author\AuthorRepository;
use Illuminate\Pagination\LengthAwarePaginator;

final class AuthorService
{
    public function __construct(
        protected AuthorRepository $authorRepository
    ) {}

    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return $this->authorRepository->paginate($perPage);
    }

    public function create(array $data): Author
    {
        return $this->authorRepository->create($data);
    }

    public function update(Author $author, array $data): Author
    {
        return $this->authorRepository->update($author, $data);
    }

    public function delete(Author $author): void
    {
        $this->authorRepository->delete($author);
    }
}
