<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SendEmailVerificationLink;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class EmailVerificationNotificationController extends Controller
{
    public function __construct(
        private readonly SendEmailVerificationLink $sendEmailVerificationLink
    ) {}

    /**
     * Email a new verification link.
     *
     * Use it when the link from the registration email was lost or has expired. Nothing is sent when the address is
     * already verified.
     */
    public function store(Request $request): Response
    {
        $this->sendEmailVerificationLink->handle($request->user());

        return response()->noContent();
    }
}
