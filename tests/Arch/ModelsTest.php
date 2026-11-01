<?php

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;

arch('models declare $fillable and $hidden arrays instead of attributes')
    ->expect('App\Models')
    ->classes()
    ->not->toHaveAttribute(Fillable::class)
    ->not->toHaveAttribute(Hidden::class);

arch('model concerns are traits')
    ->expect('App\Models\Concerns')
    ->toBeTraits();
