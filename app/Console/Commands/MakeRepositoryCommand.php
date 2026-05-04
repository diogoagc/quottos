<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;

#[Signature('make:repository {name}')]
#[Description('Create a new repository class')]
class MakeRepositoryCommand extends MakeClassCommand
{
    protected function baseNamespace(): string
    {
        return 'App\\Repositories';
    }

    protected function basePath(): string
    {
        return 'Repositories';
    }

    protected function stubPath(): string
    {
        return 'stubs/repository.stub';
    }

    protected function typeName(): string
    {
        return 'Repository';
    }
}
