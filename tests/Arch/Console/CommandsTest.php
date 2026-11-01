<?php

arch('commands only live in the Commands folder')
    ->expect('App')
    ->not->toHaveSuffix('Command')
    ->ignoring('App\Console\Commands');
