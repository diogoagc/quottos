<?php

arch('the code is free of debugging and deprecated PHP functions')
    ->preset()->php();

arch('the code avoids insecure PHP functions')
    ->preset()->security();

arch('the code follows the Laravel conventions, including resource-only controllers')
    ->preset()->laravel();
