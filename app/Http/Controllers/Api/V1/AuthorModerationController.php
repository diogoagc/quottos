<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Moderation\UpdateModerationRequest;
use App\Http\Resources\AuthorResource;
use App\Models\Author;
use App\Services\Author\AuthorService;

final class AuthorModerationController extends Controller
{
    public function __construct(
        private readonly AuthorService $authorService
    ) {}

    /**
     * Moderate an author.
     *
     * Admins only. Approve the author, or reject it with an optional reason for its owner.
     */
    public function update(UpdateModerationRequest $request, Author $author): AuthorResource
    {
        $author = $this->authorService->moderate($author, $request->user(), $request->payload());

        return new AuthorResource($author);
    }
}
