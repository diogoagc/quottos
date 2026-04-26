<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

#[Signature('make:repository {name}')]
#[Description('Create a new repository class')]
class MakeRepositoryCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $name = Str::studly($this->argument('name'));

        if (!str_ends_with($name, 'Repository')) {
            $name .= 'Repository';
        }

        $path = app_path("Repositories/{$name}.php");
        $namespace = 'App\\Repositories';

        if (File::exists($path)) {
            $this->error("Repository already exists: {$name}");
            return self::FAILURE;
        }

        File::ensureDirectoryExists(dirname($path));

        $stub = File::get(base_path('stubs/repository.stub'));

        $content = str_replace(
            ['{{ namespace }}', '{{ class }}'],
            [$namespace, $name],
            $stub
        );

        File::put($path, $content);

        $this->info("Repository created successfully: {$path}");

        return self::SUCCESS;
    }
}
