<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\AuthService;

final class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly AuthService $authService
    ) {}

    /**
     * Register a new user and issue their first access token.
     */
    public function store(RegisterRequest $request): UserResource
    {
        $result = $this->authService->register($request->validated());

        return (new UserResource($result['user']))->withToken($result['token']);
    }
}
