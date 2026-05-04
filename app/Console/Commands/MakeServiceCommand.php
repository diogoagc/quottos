<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;

#[Signature('make:service {name}')]
#[Description('Create a new service class')]
class MakeServiceCommand extends MakeClassCommand
{
    protected function baseNamespace(): string
    {
        return 'App\\Services';
    }

    protected function basePath(): string
    {
        return 'Services';
    }

    protected function stubPath(): string
    {
        return 'stubs/service.stub';
    }

    protected function typeName(): string
    {
        return 'Service';
    }
}
