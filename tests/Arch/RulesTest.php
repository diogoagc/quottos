<?php

use Illuminate\Contracts\Validation\ValidationRule;

arch('validation rules are final and implement ValidationRule')
    ->expect('App\Rules')
    ->toBeFinal()
    ->toImplement(ValidationRule::class);
