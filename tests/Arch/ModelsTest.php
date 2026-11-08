<?php

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

arch('models declare $fillable and $hidden arrays instead of attributes')
    ->expect('App\Models')
    ->classes()
    ->not->toHaveAttribute(Fillable::class)
    ->not->toHaveAttribute(Hidden::class);

arch('models use UUID primary keys')
    ->expect('App\Models')
    ->classes()
    ->toUseTrait(HasUuids::class);

arch('model concerns are traits')
    ->expect('App\Models\Concerns')
    ->toBeTraits();
