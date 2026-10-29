<?php

namespace App\Services\Author;

use App\Dtos\Author\StoreAuthorDto;
use App\Dtos\Author\UpdateAuthorDto;
use App\Exceptions\ResourceInUseException;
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

    public function create(StoreAuthorDto $payload): Author
    {
        return $this->authorRepository->create($payload->toArray());
    }

    public function update(Author $author, UpdateAuthorDto $payload): Author
    {
        return $this->authorRepository->update($author, $payload->toArray());
    }

    /**
     * @throws ResourceInUseException
     */
    public function delete(Author $author): void
    {
        if ($this->authorRepository->hasQuotes($author)) {
            throw ResourceInUseException::stillHas($author, 'quotes');
        }

        $this->authorRepository->delete($author);
    }
}
