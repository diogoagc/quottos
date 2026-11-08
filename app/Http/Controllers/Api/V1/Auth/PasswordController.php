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
     * Every other device is logged out, because only the access token used for this request is kept.
     */
    public function update(UpdatePasswordRequest $request): Response
    {
        $this->authService->updatePassword($request->user(), $request->validated('password'));

        return response()->noContent();
    }
}
