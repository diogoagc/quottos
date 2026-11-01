<?php

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

arch('resources are JSON:API resources')
    ->expect('App\Http\Resources')
    ->toExtend(JsonApiResource::class)
    ->toHaveSuffix('Resource');

arch('resources only live in the Resources folder')
    ->expect('App')
    ->not->toHaveSuffix('Resource')
    ->ignoring('App\Http\Resources');

arch('only resources extend the base resource class')
    ->expect('App')
    ->not->toExtend(JsonResource::class)
    ->ignoring('App\Http\Resources');
