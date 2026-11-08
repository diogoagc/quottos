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
     * Show the user the access token belongs to.
     */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Update the name and email of the user the access token belongs to.
     */
    public function update(UpdateProfileRequest $request): UserResource
    {
        $user = $this->userService->update($request->user(), $request->payload());

        return new UserResource($user);
    }

    /**
     * Delete the account the access token belongs to, with all of its tokens.
     *
     * The last admin can't delete their account, so the application always keeps an admin.
     */
    public function destroy(DeleteAccountRequest $request): Response
    {
        $this->userService->delete($request->user());

        return response()->noContent();
    }
}
