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

    public function index(IndexAuthorRequest $request): AnonymousResourceCollection
    {
        return AuthorResource::collection(
            $this->authorService->paginate($request->user(), $request->perPage())
        );
    }

    public function store(StoreAuthorRequest $request): AuthorResource
    {
        $author = $this->authorService->create($request->payload());

        return new AuthorResource($author);
    }

    public function show(Author $author): AuthorResource
    {
        Gate::authorize('view', $author);

        return new AuthorResource($author);
    }

    public function update(UpdateAuthorRequest $request, Author $author): AuthorResource
    {
        $author = $this->authorService->update($author, $request->payload());

        return new AuthorResource($author);
    }

    public function destroy(Author $author): Response
    {
        Gate::authorize('delete', $author);

        $this->authorService->delete($author);

        return response()->noContent();
    }
}
