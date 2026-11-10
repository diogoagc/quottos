<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\DeleteAccountRequest;
use App\Http\Requests\Api\V1\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\User\UserService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class CurrentUserController extends Controller
{
    public function __construct(
        private readonly UserService $userService
    ) {}

    /**
     * Show the current user.
     *
     * The current user is the one the access token belongs to.
     */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Update the current user's name and email.
     *
     * Works before the email address is verified, so a mistyped address can be fixed. A new email address must be
     * verified again: a verification link is sent to it, and until it is used, the token only works for the account,
     * the verification endpoints and logging out.
     */
    public function update(UpdateProfileRequest $request): UserResource
    {
        $user = $this->userService->update($request->user(), $request->payload());

        return new UserResource($user);
    }

    /**
     * Delete the current user's account.
     *
     * All of the account's access tokens are revoked, and the account is deleted with its authors, categories and
     * quotes, which disappear from the API. The email stays taken. The last admin can't delete their account, so the
     * application always keeps an admin.
     */
    public function destroy(DeleteAccountRequest $request): Response
    {
        $this->userService->delete($request->user());

        return response()->noContent();
    }
}
