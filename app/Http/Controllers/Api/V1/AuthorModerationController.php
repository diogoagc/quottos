<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Author\ModerateAuthor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Moderation\UpdateModerationRequest;
use App\Http\Resources\AuthorResource;
use App\Models\Author;

final class AuthorModerationController extends Controller
{
    public function __construct(
        private readonly ModerateAuthor $moderateAuthor
    ) {}

    /**
     * Moderate an author.
     *
     * Admins only. Approve the author, or reject it with an optional reason for its owner. Send the `revision` you
     * reviewed: the decision is refused with a 409 if the author was edited since, or if it isn't pending.
     */
    public function update(UpdateModerationRequest $request, Author $author): AuthorResource
    {
        $author = $this->moderateAuthor->handle($author, $request->user(), $request->payload());

        return new AuthorResource($author);
    }
}
