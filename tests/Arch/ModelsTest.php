<?php

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Symfony\Component\Finder\Finder;

arch('models declare $fillable and $hidden arrays instead of attributes')
    ->expect('App\Models')
    ->classes()
    ->not->toHaveAttribute(Fillable::class)
    ->not->toHaveAttribute(Hidden::class);

arch('models use UUID primary keys')
    ->expect('App\Models')
    ->classes()
    ->toUseTrait(HasUuids::class);

arch('model concerns are traits')
    ->expect('App\Models\Concerns')
    ->toBeTraits();

it('starts every Eloquent query with Model::query()', function () {
    $root = dirname(__DIR__, 2);

    $models = [];

    foreach (Finder::create()->files()->name('*.php')->depth(0)->in("{$root}/app/Models") as $file) {
        $models[$file->getBasename('.php')] = 'App\\Models\\'.$file->getBasename('.php');
    }

    // Real static methods of Eloquent's Model that run or start a query. Every other shortcut (`::where()`,
    // `::find()`, …) isn't a method of the model at all: `__callStatic()` forwards it to a query builder.
    $queryingMethods = ['all', 'with', 'on', 'onWriteConnection', 'destroy'];

    $files = Finder::create()->files()->name('*.php')->in([
        "{$root}/app",
        "{$root}/database",
        "{$root}/routes",
        "{$root}/tests",
    ]);

    $shortcuts = [];

    foreach ($files as $file) {
        preg_match_all('/\b(\w+)::(\w+)\(/', $file->getContents(), $staticCalls, PREG_SET_ORDER);

        foreach ($staticCalls as [$staticCall, $class, $method]) {
            $model = $models[$class] ?? null;

            if ($model === null || $method === 'query') {
                continue;
            }

            if (! method_exists($model, $method) || in_array($method, $queryingMethods, true)) {
                $shortcuts[] = "{$file->getRelativePathname()}: {$staticCall}…)";
            }
        }
    }

    expect($shortcuts)->toBe([]);
});
