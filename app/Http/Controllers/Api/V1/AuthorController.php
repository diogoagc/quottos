<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Author\StoreAuthorRequest;
use App\Http\Requests\Api\V1\Author\UpdateAuthorRequest;
use App\Models\Author;
use App\Services\Author\AuthorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuthorController extends Controller
{
    public function __construct(
        protected AuthorService $authorService
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'authors' => $this->authorService->paginate($request->integer('per_page', 15)),
        ]);
    }

    public function store(StoreAuthorRequest $request): JsonResponse
    {
        $author = $this->authorService->create($request->payload());

        return response()->json([
            'message' => 'Author created successfully.',
            'author' => $author,
        ], 201);
    }

    public function show(Author $author): JsonResponse
    {
        return response()->json([
            'author' => $author,
        ]);
    }

    public function update(UpdateAuthorRequest $request, Author $author): JsonResponse
    {
        $author = $this->authorService->update($author, $request->payload());

        return response()->json([
            'message' => 'Author updated successfully.',
            'author' => $author,
        ]);
    }

    public function destroy(Author $author): JsonResponse
    {
        $this->authorService->delete($author);

        return response()->json([], 204);
    }
}
