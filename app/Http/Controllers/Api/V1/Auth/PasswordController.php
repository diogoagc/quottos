<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\UpdatePasswordRequest;
use App\Services\Auth\AuthService;
use Illuminate\Http\Response;

final class PasswordController extends Controller
{
    public function __construct(
        private readonly AuthService $authService
    ) {}

    /**
     * Change the password.
     *
     * Every access token of the account is revoked, the one used for this request included, so every device must log
     * in again with the new password.
     */
    public function update(UpdatePasswordRequest $request): Response
    {
        $this->authService->updatePassword($request->user(), $request->validated('password'));

        return response()->noContent();
    }
}
