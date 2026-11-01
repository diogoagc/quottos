<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->temporaryAppPath = sys_get_temp_dir().'/quottos-make-repository';

    $this->app->useAppPath($this->temporaryAppPath);
});

afterEach(function () {
    File::deleteDirectory($this->temporaryAppPath);
});

it('creates a repository class from the stub', function () {
    $this->artisan('make:repository', ['name' => 'Quote/QuoteArchiveRepository'])->assertSuccessful();

    expect(File::get(app_path('Repositories/Quote/QuoteArchiveRepository.php')))
        ->toContain('namespace App\Repositories\Quote;')
        ->toContain('final class QuoteArchiveRepository');
});

it('turns every part of the name into StudlyCase', function () {
    $this->artisan('make:repository', ['name' => 'quote/quote_archive_repository'])->assertSuccessful();

    expect(app_path('Repositories/Quote/QuoteArchiveRepository.php'))->toBeFile();
});

it('fails when the repository already exists', function () {
    $this->artisan('make:repository', ['name' => 'QuoteArchiveRepository']);

    $this->artisan('make:repository', ['name' => 'QuoteArchiveRepository'])
        ->expectsOutputToContain('Repository already exists: QuoteArchiveRepository')
        ->assertFailed();
});
