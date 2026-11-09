<?php

namespace App\Services\Category;

use App\Dtos\Category\StoreCategoryDto;
use App\Dtos\Category\UpdateCategoryDto;
use App\Dtos\Moderation\UpdateModerationDto;
use App\Enums\ModerationStatus;
use App\Exceptions\ContentQuotaExceededException;
use App\Exceptions\ModerationConflictException;
use App\Exceptions\ResourceInUseException;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\QueryBuilder;

final class CategoryService
{
    /**
     * Paginate categories using the request's `filter`, `sort` and `include` query parameters.
     *
     * - Scope: categories are private, so users list only their own, while admins list everyone's.
     * - Filters: `name` (partial match, commas included), `mine` (0/1, the user's categories) and `status` (moderation status).
     * - Sorts: `created_at` and `name`. Newest first by default.
     * - Includes: `quotes` and `creator`. They are eager loaded, so the resource never loads them one category at a time.
     *
     * @return LengthAwarePaginator<int, Category>
     */
    public function paginate(User $user, int $perPage = 15): LengthAwarePaginator
    {
        $categories = Category::query()->when(
            ! $user->isAdmin(),
            fn (Builder $query): Builder => $query->ownedBy($user),
        );

        return QueryBuilder::for($categories)
            ->allowedFilters(
                AllowedFilter::partial('name')->delimiter(''),
                AllowedFilter::callback('mine', function (Builder $query, mixed $value) use ($user): Builder {
                    /** @var Builder<Category> $query */
                    return $query->when(
                        filter_var($value, FILTER_VALIDATE_BOOLEAN),
                        fn (Builder $query): Builder => $query->ownedBy($user),
                    );
                }),
                AllowedFilter::exact('status'),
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

    /**
     * Create a category for the owner, the logged-in user (`HasCreator` makes them its creator).
     *
     * The owner's row is locked before their content is counted, so two requests can't both pass the content quota
     * and end above it.
     *
     * @throws ContentQuotaExceededException
     * @throws ValidationException
     */
    public function create(User $owner, StoreCategoryDto $payload): Category
    {
        try {
            return DB::transaction(function () use ($owner, $payload): Category {
                User::query()->whereKey($owner->getKey())->lockForUpdate()->first();

                if ($owner->hasReachedContentQuota()) {
                    throw ContentQuotaExceededException::reached();
                }

                return Category::query()->create($payload->toArray());
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->nameTaken();
        }
    }

    /**
     * A new name sends the category back to pending as a new revision (see `HasModeration`).
     *
     * The row is read again and locked first, so the edit is compared with the stored status and revision even when
     * an admin moderated the category after it was loaded.
     *
     * @throws ValidationException
     */
    public function update(Category $category, UpdateCategoryDto $payload): Category
    {
        try {
            return DB::transaction(function () use ($category, $payload): Category {
                $category = Category::query()->whereKey($category->getKey())->lockForUpdate()->firstOrFail();

                $category->update($payload->toArray());

                return $category;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->nameTaken();
        }
    }

    /**
     * Delete the category permanently. Only deleting an account soft deletes categories.
     *
     * The row is locked before the check, so a quote tagged in between gets a 409 instead of a foreign key error.
     * Soft deleted quotes count too, since their category links still point to the category.
     *
     * @throws ResourceInUseException
     */
    public function delete(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            Category::query()->whereKey($category->getKey())->lockForUpdate()->first();

            if ($category->quotes()->withTrashed()->exists()) {
                throw ResourceInUseException::stillHas($category, 'quotes');
            }

            $category->forceDelete();
        });
    }

    /**
     * Approve or reject the category as the given admin.
     *
     * The decision is about the revision the admin reviewed, and only a pending category can get one. The row is
     * read again and locked first, so an edit saved in between makes the decision stale instead of approving a name
     * the admin never saw.
     *
     * @throws ModerationConflictException
     */
    public function moderate(Category $category, User $moderator, UpdateModerationDto $payload): Category
    {
        return DB::transaction(function () use ($category, $moderator, $payload): Category {
            $category = Category::query()->whereKey($category->getKey())->lockForUpdate()->firstOrFail();

            if ($category->revision !== $payload->revision) {
                throw ModerationConflictException::staleRevision($category, $payload->revision);
            }

            if (! $category->isPending()) {
                throw ModerationConflictException::notPending($category);
            }

            if ($payload->status === ModerationStatus::Approved) {
                $category->markAsApprovedBy($moderator);
            } else {
                $category->markAsRejectedBy($moderator, $payload->rejectionReason);
            }

            $category->save();

            return $category;
        });
    }

    /**
     * Two requests with the same name can both pass `UniqueNameForOwner` before either one is saved. The second one
     * then hits the `(created_by, lower(name))` unique index, and gets the rule's 422 instead of a 500.
     */
    private function nameTaken(): ValidationException
    {
        return ValidationException::withMessages([
            'name' => __('validation.unique', ['attribute' => 'name']),
        ]);
    }
}
