<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\User\IndexUserRequest;
use App\Http\Requests\Api\V1\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\User\UserService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class UserController extends Controller
{
    public function __construct(
        private readonly UserService $userService
    ) {}

    /**
     * List users.
     *
     * Admins only.
     */
    public function index(IndexUserRequest $request): AnonymousResourceCollection
    {
        return UserResource::collection(
            $this->userService->paginate($request->perPage())
        );
    }

    /**
     * Show a user.
     *
     * A user can fetch their own account, and an admin can fetch any account.
     */
    public function show(User $user): UserResource
    {
        Gate::authorize('view', $user);

        return new UserResource($user);
    }

    /**
     * Update a user.
     *
     * Admins only. The name and the admin flag can change, but the last admin can't be demoted. The email of an
     * account can't be changed: sending one answers 422.
     */
    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $user = $this->userService->update($user, $request->payload());

        return new UserResource($user);
    }

    /**
     * Delete a user.
     *
     * Admins only, and the last admin can't be deleted. The user's access tokens are revoked, and the account is
     * deleted with its authors, categories and quotes, as when users delete their own account.
     */
    public function destroy(User $user): Response
    {
        Gate::authorize('delete', $user);

        $this->userService->delete($user);

        return response()->noContent();
    }
}
