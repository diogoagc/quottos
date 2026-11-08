<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class AccessTokenController extends Controller
{
    public function __construct(
        private readonly AuthService $authService
    ) {}

    /**
     * Log in.
     *
     * Check the credentials and issue a new access token in `meta.token`. The user is logged in for this request only,
     * without a session, so the response shows them their own account.
     *
     * @throws ValidationException
     */
    public function store(LoginRequest $request): UserResource
    {
        $result = $this->authService->login($request->validated());

        Auth::setUser($result['user']);

        return (new UserResource($result['user']))->withToken($result['token']);
    }

    /**
     * Log out.
     *
     * Revoke the access token used for this request.
     */
    public function destroy(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }
}
