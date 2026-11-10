<?php

arch('actions are final classes that do their one job in handle()')
    ->expect('App\Actions')
    ->classes()
    ->toBeFinal()
    ->toHaveMethod('handle');
