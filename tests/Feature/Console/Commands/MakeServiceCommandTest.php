<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->temporaryAppPath = sys_get_temp_dir().'/quottos-make-service';

    $this->app->useAppPath($this->temporaryAppPath);
});

afterEach(function () {
    File::deleteDirectory($this->temporaryAppPath);
});

it('creates a service class from the stub', function () {
    $this->artisan('make:service', ['name' => 'Quote/QuoteArchiveService'])->assertSuccessful();

    expect(File::get(app_path('Services/Quote/QuoteArchiveService.php')))
        ->toContain('namespace App\Services\Quote;')
        ->toContain('final class QuoteArchiveService');
});

it('turns every part of the name into StudlyCase', function () {
    $this->artisan('make:service', ['name' => 'quote/quote_archive_service'])->assertSuccessful();

    expect(app_path('Services/Quote/QuoteArchiveService.php'))->toBeFile();
});

it('fails when the service already exists', function () {
    $this->artisan('make:service', ['name' => 'QuoteArchiveService']);

    $this->artisan('make:service', ['name' => 'QuoteArchiveService'])
        ->expectsOutputToContain('Service already exists: QuoteArchiveService')
        ->assertFailed();
});
