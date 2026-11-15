<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use Illuminate\Support\Facades\Auth;

final class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly RegisterUser $registerUser
    ) {}

    /**
     * Register a new user.
     *
     * Issue the new user's first access token in `meta.token`. They are logged in for this request only, without
     * a session, so the response shows them their own account.
     *
     * A verification link is emailed to the new address. Until it is used, the token only works for the account, the
     * verification endpoints and logging out. The email can't be changed afterwards. An account that never verifies
     * its email is deleted after a few days, which frees the email.
     */
    public function store(RegisterRequest $request): UserResource
    {
        $result = $this->registerUser->handle($request->validated());

        Auth::setUser($result['user']);

        /** @status 201 */
        return (new UserResource($result['user']))->withToken($result['token']);
    }
}
