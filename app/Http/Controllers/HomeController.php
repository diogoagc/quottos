<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

final class HomeController extends Controller
{
    /**
     * Describe the API: its name and version, and where it and its documentation live.
     *
     * Quottos is an API, so its root answers JSON:API too, instead of a page.
     */
    public function show(): JsonResponse
    {
        return response()->json([
            'meta' => [
                'name' => config('app.name').' API',
                'version' => 'v1',
            ],
            'links' => [
                'self' => url('/'),
                'api' => url('api/v1'),
                'docs' => url('docs/api'),
                'openapi' => url('docs/api.json'),
            ],
        ], headers: ['Content-Type' => 'application/vnd.api+json']);
    }
}
