<?php

namespace App\Http\Resources;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * @property Category $resource
 */
class CategoryResource extends JsonApiResource
{
    /**
     * The resource's relationships.
     *
     * @var array<string, class-string<JsonApiResource>>
     */
    public $relationships = [
        'quotes' => QuoteResource::class,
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
            'name',
            'slug',
            'status',
            'revision',
            'rejection_reason',
            'moderated_at',
            'created_at',
            'updated_at',
        ];
    }
}
