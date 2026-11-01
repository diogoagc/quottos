<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;

final class CurrentUserController extends Controller
{
    /**
     * Show the user the access token belongs to.
     */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
