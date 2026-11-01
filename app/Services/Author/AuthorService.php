<?php

namespace App\Services\Author;

use App\Dtos\Author\StoreAuthorDto;
use App\Dtos\Author\UpdateAuthorDto;
use App\Exceptions\ResourceInUseException;
use App\Models\Author;
use App\Models\User;
use App\Repositories\Author\AuthorRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class AuthorService
{
    public function __construct(
        private readonly AuthorRepository $authorRepository
    ) {}

    /**
     * Authors are private: users list only their own, while admins list everyone's.
     *
     * @return LengthAwarePaginator<int, Author>
     */
    public function paginate(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return $this->authorRepository->paginate($perPage, ownedBy: $user->isAdmin() ? null : $user);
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
     * The row is locked before the check, so a quote created in between gets a 409 instead of a foreign key error.
     *
     * @throws ResourceInUseException
     */
    public function delete(Author $author): void
    {
        DB::transaction(function () use ($author): void {
            $this->authorRepository->lockForUpdate($author);

            if ($this->authorRepository->hasQuotes($author)) {
                throw ResourceInUseException::stillHas($author, 'quotes');
            }

            $this->authorRepository->delete($author);
        });
    }
}
