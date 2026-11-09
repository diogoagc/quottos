<?php

namespace App\Services\User;

use App\Dtos\User\UpdateUserDto;
use App\Exceptions\LastAdminException;
use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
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
     * `is_admin` and `email_verified_at` aren't fillable, so they are set with forceFill().
     *
     * A new email address isn't verified: the user gets a verification link for it, and must use it before they can
     * use the API again.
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
            $user = DB::transaction(function () use ($user, $payload): User {
                if ($payload->isAdmin === false && $this->isLastAdmin($user)) {
                    throw LastAdminException::cannotDemote();
                }

                $user->fill($payload->toArray());

                if ($payload->isAdmin !== null) {
                    $user->forceFill(['is_admin' => $payload->isAdmin]);
                }

                if ($user->isDirty('email')) {
                    $user->forceFill(['email_verified_at' => null]);
                }

                $user->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'email']),
            ]);
        }

        if ($user->wasChanged('email')) {
            $user->sendEmailVerificationNotification();
        }

        return $user;
    }

    /**
     * `is_admin` isn't fillable, so it is set with forceFill().
     */
    public function promoteToAdmin(User $user): void
    {
        $user->forceFill(['is_admin' => true])->save();
    }

    /**
     * Delete the account: revoke the user's access tokens, and soft delete the user with their authors, categories
     * and quotes, all in one transaction.
     *
     * The content gets the user's own `deleted_at`, so `restore()` can tell it from content deleted at another time.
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

            foreach ($this->ownedContent($user) as $content) {
                $content->toBase()->update(['deleted_at' => $user->deleted_at]);
            }
        });
    }

    /**
     * Restore a deleted account with the content that was deleted with it.
     *
     * Only content whose `deleted_at` is the account's comes back: quotes, authors and categories the user deleted
     * themselves were deleted permanently and are gone.
     */
    public function restore(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $deletedAt = $user->deleted_at;

            $user->restore();

            foreach ($this->ownedContent($user) as $content) {
                $content->onlyTrashed()->where('deleted_at', $deletedAt)->toBase()->update(['deleted_at' => null]);
            }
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
