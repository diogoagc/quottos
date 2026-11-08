<?php

namespace App\Services\User;

use App\Dtos\User\UpdateUserDto;
use App\Exceptions\LastAdminException;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

final class UserService
{
    /**
     * Paginate users using the request's `filter` and `sort` query parameters.
     *
     * - Filters: `name` and `email` (partial match, commas included) and `admin` (0/1).
     * - Sorts: `created_at`, `name` and `email`. Newest first by default.
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return QueryBuilder::for(User::class)
            ->allowedFilters(
                AllowedFilter::partial('name')->delimiter(''),
                AllowedFilter::partial('email')->delimiter(''),
                AllowedFilter::callback('admin', fn (Builder $query, mixed $value): Builder => $query->where(
                    'is_admin',
                    filter_var($value, FILTER_VALIDATE_BOOLEAN),
                )),
            )
            ->allowedSorts('created_at', 'name', 'email')
            ->defaultSort('-created_at', '-id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findByEmail(string $email): ?User
    {
        return User::query()
            ->where('email', $email)
            ->first();
    }

    /**
     * `is_admin` isn't fillable, so it is set with forceFill().
     *
     * Two requests with the same email can both pass the `unique` rule before either one is saved. The second one then
     * hits the unique index, and gets the rule's 422 instead of a 500.
     *
     * @throws LastAdminException
     * @throws ValidationException
     */
    public function update(User $user, UpdateUserDto $payload): User
    {
        try {
            return DB::transaction(function () use ($user, $payload): User {
                if ($payload->isAdmin === false && $this->isLastAdmin($user)) {
                    throw LastAdminException::cannotDemote();
                }

                $user->fill($payload->toArray());

                if ($payload->isAdmin !== null) {
                    $user->forceFill(['is_admin' => $payload->isAdmin]);
                }

                $user->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'email']),
            ]);
        }
    }

    /**
     * `is_admin` isn't fillable, so it is set with forceFill().
     */
    public function promoteToAdmin(User $user): void
    {
        $user->forceFill(['is_admin' => true])->save();
    }

    /**
     * Delete the user and revoke their access tokens, which have no foreign key to cascade from.
     *
     * Their authors, categories and quotes stay, with no creator (`created_by` is set to null on delete).
     *
     * @throws LastAdminException
     */
    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            if ($this->isLastAdmin($user)) {
                throw LastAdminException::cannotDelete();
            }

            $user->tokens()->delete();
            $user->delete();
        });
    }

    /**
     * Determine whether the user is the only admin left.
     *
     * The admins are locked first, so two admins demoting or deleting each other at the same time can't both
     * pass the check and leave no admin. Call it inside a transaction.
     */
    private function isLastAdmin(User $user): bool
    {
        $adminIds = User::query()
            ->where('is_admin', true)
            ->lockForUpdate()
            ->pluck('id');

        return $adminIds->all() === [$user->getKey()];
    }
}
