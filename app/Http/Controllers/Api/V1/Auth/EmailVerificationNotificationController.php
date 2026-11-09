<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AuthService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class EmailVerificationNotificationController extends Controller
{
    public function __construct(
        private readonly AuthService $authService
    ) {}

    /**
     * Email a new verification link.
     *
     * Use it when the link from the registration email was lost or has expired. Nothing is sent when the address is
     * already verified.
     */
    public function store(Request $request): Response
    {
        $this->authService->sendEmailVerificationLink($request->user());

        return response()->noContent();
    }
}
