<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SendPasswordResetToken;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ForgotPasswordRequest;
use Illuminate\Http\Response;

final class PasswordResetTokenController extends Controller
{
    public function __construct(
        private readonly SendPasswordResetToken $sendPasswordResetToken
    ) {}

    /**
     * Email a password reset token.
     *
     * The response is the same whether or not the email has an account.
     */
    public function store(ForgotPasswordRequest $request): Response
    {
        $this->sendPasswordResetToken->handle($request->validated('email'));

        return response()->noContent();
    }
}
