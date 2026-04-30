<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

abstract class MakeClassCommand extends Command
{
    abstract protected function baseNamespace(): string;

    abstract protected function basePath(): string;

    abstract protected function stubPath(): string;

    abstract protected function typeName(): string;

    public function handle(): int
    {
        $input = str_replace('/', '\\', $this->argument('name'));

        $parts = explode('\\', $input);

        $class = Str::studly(array_pop($parts)); // no suffix added

        $folders = collect($parts)
            ->map(fn($part) => Str::studly($part));

        $subNamespace = $folders->implode('\\');

        $namespace = $this->baseNamespace()
            . ($subNamespace ? "\\{$subNamespace}" : '');

        $relativePath = $folders
            ->push($class)
            ->implode(DIRECTORY_SEPARATOR);

        $path = app_path($this->basePath() . DIRECTORY_SEPARATOR . $relativePath . '.php');

        if (File::exists($path)) {
            $this->error("{$this->typeName()} already exists: {$class}");
            return self::FAILURE;
        }

        File::ensureDirectoryExists(dirname($path));

        $stub = File::get(base_path($this->stubPath()));

        $content = str_replace(
            ['{{ namespace }}', '{{ class }}'],
            [$namespace, $class],
            $stub
        );

        File::put($path, $content);

        $this->info("{$this->typeName()} created successfully: {$path}");

        return self::SUCCESS;
    }
}