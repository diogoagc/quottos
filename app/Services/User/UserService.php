<?php

namespace App\Services\User;

use App\Dtos\User\UpdateUserDto;
use App\Exceptions\LastAdminException;
use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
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

    /**
     * `is_admin` isn't fillable, so it is set with forceFill(). The email of an account never changes.
     *
     * @throws LastAdminException
     */
    public function update(User $user, UpdateUserDto $payload): User
    {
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
    }

    /**
     * Delete the account: revoke the user's access tokens, and soft delete the user with their authors, categories
     * and quotes, all in one transaction.
     *
     * The content gets the user's own `deleted_at`, so the `RestoreUser` action can tell it from content deleted at another time.
     * Its rows are updated in bulk, without model events or a new `updated_at`. The soft deleted user keeps their
     * email, so it can't be registered again.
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

            Model::withoutTimestamps(function () use ($user): void {
                foreach ($this->ownedContent($user) as $content) {
                    $content->update(['deleted_at' => $user->deleted_at]);
                }
            });
        });
    }

    /**
     * Queries for the quotes, authors and categories the user created.
     *
     * @return list<Builder<Quote>|Builder<Author>|Builder<Category>>
     */
    private function ownedContent(User $user): array
    {
        return [
            Quote::query()->ownedBy($user),
            Author::query()->ownedBy($user),
            Category::query()->ownedBy($user),
        ];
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
