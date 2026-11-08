<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AuthService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AllAccessTokensController extends Controller
{
    public function __construct(
        private readonly AuthService $authService
    ) {}

    /**
     * Log out of all devices.
     *
     * Revoke every access token of the user, including the one used for this request.
     */
    public function destroy(Request $request): Response
    {
        $this->authService->logoutAllDevices($request->user());

        return response()->noContent();
    }
}
