<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Author\IndexAuthorRequest;
use App\Http\Requests\Api\V1\Author\StoreAuthorRequest;
use App\Http\Requests\Api\V1\Author\UpdateAuthorRequest;
use App\Http\Resources\AuthorResource;
use App\Models\Author;
use App\Services\Author\AuthorService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class AuthorController extends Controller
{
    public function __construct(
        private readonly AuthorService $authorService
    ) {}

    /**
     * List authors.
     *
     * A user gets their own authors, and an admin gets every user's. Use `filter[creator]` to narrow the visible list by owner.
     */
    public function index(IndexAuthorRequest $request): AnonymousResourceCollection
    {
        return AuthorResource::collection(
            $this->authorService->paginate($request->user(), $request->perPage())
        );
    }

    /**
     * Create an author.
     *
     * An account can own at most 1000 quotes, authors and categories together: past that, creating one answers 409.
     */
    public function store(StoreAuthorRequest $request): AuthorResource
    {
        $author = $this->authorService->create($request->user(), $request->payload());

        /** @status 201 */
        return new AuthorResource($author);
    }

    /**
     * Show an author.
     *
     * Authors are private: only their owner and admins can see one. Anyone else gets a 404, as if it didn't exist.
     */
    public function show(Author $author): AuthorResource
    {
        Gate::authorize('view', $author);

        return new AuthorResource($author);
    }

    /**
     * Update an author.
     *
     * Only its owner and admins can. The name must be unique among the owner's authors, ignoring case. A new name
     * makes a new revision and sends the author back to pending, until an admin approves it again.
     */
    public function update(UpdateAuthorRequest $request, Author $author): AuthorResource
    {
        $author = $this->authorService->update($author, $request->payload());

        return new AuthorResource($author);
    }

    /**
     * Delete an author.
     *
     * Only its owner and admins can. The author is deleted permanently. An author that still has quotes can't be
     * deleted: that answers 409.
     */
    public function destroy(Author $author): Response
    {
        Gate::authorize('delete', $author);

        $this->authorService->delete($author);

        return response()->noContent();
    }
}
