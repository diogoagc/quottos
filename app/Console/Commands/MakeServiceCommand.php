<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

#[Signature('make:service {name}')]
#[Description('Create a new service class')]
class MakeServiceCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $name = Str::studly($this->argument('name'));

        if (!str_ends_with($name, 'Service')) {
            $name .= 'Service';
        }

        $path = app_path("Services/{$name}.php");
        $namespace = 'App\\Services';

        if (File::exists($path)) {
            $this->error("Service already exists: {$name}");
            return self::FAILURE;
        }

        File::ensureDirectoryExists(dirname($path));

        $stub = File::get(base_path('stubs/service.stub'));

        $content = str_replace(
            ['{{ namespace }}', '{{ class }}'],
            [$namespace, $name],
            $stub
        );

        File::put($path, $content);

        $this->info("Service created successfully: {$path}");

        return self::SUCCESS;
    }
}
