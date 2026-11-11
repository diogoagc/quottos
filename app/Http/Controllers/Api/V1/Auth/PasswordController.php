<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\UpdatePassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\UpdatePasswordRequest;
use Illuminate\Http\Response;

final class PasswordController extends Controller
{
    public function __construct(
        private readonly UpdatePassword $updatePassword
    ) {}

    /**
     * Change the password.
     *
     * Every access token of the account is revoked, the one used for this request included, so every device must log
     * in again with the new password.
     */
    public function update(UpdatePasswordRequest $request): Response
    {
        $this->updatePassword->handle($request->user(), $request->validated('password'));

        return response()->noContent();
    }
}
