<?php

namespace App\Http\Resources;

use App\Models\Quote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * @property Quote $resource
 */
class QuoteResource extends JsonApiResource
{
    /**
     * The resource's relationships.
     *
     * @var array<string, class-string<JsonApiResource>>
     */
    public $relationships = [
        'author' => AuthorResource::class,
        'categories' => CategoryResource::class,
        'creator' => UserResource::class,
    ];

    /**
     * The resource's attributes. Plain names are read from the model, keyed entries are computed.
     *
     * @return array<int|string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'content',
            'status',
            'revision',
            'rejection_reason',
            'moderated_at',
            'created_at',
            'updated_at',
        ];
    }
}
