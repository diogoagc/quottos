<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Support\Carbon;

/**
 * @property User $resource
 */
class UserResource extends JsonApiResource
{
    /**
     * The resource's relationships.
     *
     * @var array<string, class-string<JsonApiResource>>
     */
    public $relationships = [
        // ...
    ];

    /**
     * The resource's attributes.
     *
     * Every user can see who created a quote, so the email, its verification date and the admin flag are only shown
     * when UserPolicy lets the request's user view this account. `email_verified_at` is null until the user verifies
     * their email address.
     *
     * @return array<int|string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        $canViewAccount = (bool) $request->user()?->can('view', $this->resource);

        return [
            'name',
            'email' => $this->when($canViewAccount, fn (): string => $this->resource->email),
            'email_verified_at' => $this->when($canViewAccount, fn (): ?Carbon => $this->resource->email_verified_at),
            'is_admin' => $this->when($canViewAccount, fn (): bool => $this->resource->isAdmin()),
            'created_at',
            'updated_at',
        ];
    }

    /**
     * Add the plain-text access token to the response's `meta`, so the client can send it as a Bearer token.
     */
    public function withToken(string $token): static
    {
        return $this->additional([
            'meta' => [
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ]);
    }

    /**
     * Keep the JSON:API content type, and tell browsers and proxies never to store a response that carries an access
     * token, so it can't be read back from a cache.
     */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        parent::withResponse($request, $response);

        if (isset($this->additional['meta']['token'])) {
            $response->header('Cache-Control', 'no-store');
        }
    }
}
