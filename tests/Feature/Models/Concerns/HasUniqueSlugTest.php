<?php

use App\Models\Author;

it('generates the slug from the name', function () {
    $author = Author::factory()->create(['name' => 'Albert Einstein']);

    expect($author->slug)->toBe('albert-einstein');
});

it('adds a numeric suffix when the slug is already taken', function () {
    Author::factory()->create(['name' => 'Albert Einstein']);

    $author = Author::factory()->create(['name' => 'Albert Einstein']);

    expect($author->slug)->toBe('albert-einstein-2');
});

it('normalizes a slug given on create', function () {
    $author = Author::factory()->create(['name' => 'Albert Einstein', 'slug' => 'The Physicist']);

    expect($author->slug)->toBe('the-physicist');
});

it('keeps the slug when the name changes', function () {
    $author = Author::factory()->create(['name' => 'Albert Einstien']);

    $author->update(['name' => 'Albert Einstein']);

    expect($author->fresh()->slug)->toBe('albert-einstien');
});

it('keeps the slug when a blank slug is given on update', function () {
    $author = Author::factory()->create(['name' => 'Albert Einstein']);

    $author->update(['slug' => '']);

    expect($author->fresh()->slug)->toBe('albert-einstein');
});

it('adds a numeric suffix when an updated slug is taken by another model', function () {
    Author::factory()->create(['name' => 'Albert Einstein']);
    $author = Author::factory()->create(['name' => 'Isaac Newton']);

    $author->update(['slug' => 'Albert Einstein']);

    expect($author->fresh()->slug)->toBe('albert-einstein-2');
});

it('does not count its own slug as taken when the slug is updated', function () {
    $author = Author::factory()->create(['name' => 'Albert Einstein']);

    $author->update(['slug' => 'Albert EINSTEIN']);

    expect($author->fresh()->slug)->toBe('albert-einstein');
});
