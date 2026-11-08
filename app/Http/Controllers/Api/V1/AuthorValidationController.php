<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuthorResource;
use App\Models\Author;
use App\Services\Author\AuthorService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class AuthorValidationController extends Controller
{
    public function __construct(
        private readonly AuthorService $authorService
    ) {}

    /**
     * Mark the author as validated by the admin.
     */
    public function store(Request $request, Author $author): AuthorResource
    {
        Gate::authorize('validate', $author);

        return new AuthorResource($this->authorService->validate($author, $request->user()));
    }

    /**
     * Remove the author's validation.
     */
    public function destroy(Author $author): Response
    {
        Gate::authorize('validate', $author);

        $this->authorService->unvalidate($author);

        return response()->noContent();
    }
}
