<?php

arch('policies are final')
    ->expect('App\Policies')
    ->toBeFinal();

arch('policies only live in the Policies folder')
    ->expect('App')
    ->not->toHaveSuffix('Policy')
    ->ignoring('App\Policies');

arch('policies let admins through before any other check')
    ->expect('App\Policies')
    ->toHaveMethod('before');
