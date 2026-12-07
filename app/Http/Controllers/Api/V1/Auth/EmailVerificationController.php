<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\VerifyEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\VerifyEmailRequest;
use Dedoc\Scramble\Attributes\IgnoreResponse;
use Illuminate\Http\Response;

final class EmailVerificationController extends Controller
{
    public function __construct(
        private readonly VerifyEmail $verifyEmail
    ) {}

    /**
     * Verify the email address.
     *
     * Send this request to the link from the verification email, as is, with the access token of the account it was
     * sent to. A link that was altered or has expired answers 403, and so does a link for another account or for a
     * previous email address. Verifying an address that is already verified changes nothing.
     */
    #[IgnoreResponse(422)]
    public function store(VerifyEmailRequest $request): Response
    {
        $this->verifyEmail->handle($request->user());

        return response()->noContent();
    }
}
