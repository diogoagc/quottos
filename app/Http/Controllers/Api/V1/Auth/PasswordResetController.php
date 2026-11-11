<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\ResetPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class PasswordResetController extends Controller
{
    public function __construct(
        private readonly ResetPassword $resetPassword
    ) {}

    /**
     * Reset the password.
     *
     * Set a new password with the token from the reset email. Every access token is revoked, so every device logs in
     * again.
     *
     * @throws ValidationException
     */
    public function store(ResetPasswordRequest $request): Response
    {
        $this->resetPassword->handle($request->validated());

        return response()->noContent();
    }
}
