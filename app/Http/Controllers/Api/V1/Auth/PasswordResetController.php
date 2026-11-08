<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use App\Services\Auth\AuthService;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class PasswordResetController extends Controller
{
    public function __construct(
        private readonly AuthService $authService
    ) {}

    /**
     * Set a new password with the token from the reset email and log out every device.
     *
     * @throws ValidationException
     */
    public function store(ResetPasswordRequest $request): Response
    {
        $this->authService->resetPassword($request->validated());

        return response()->noContent();
    }
}
