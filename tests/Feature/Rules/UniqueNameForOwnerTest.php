<?php

use App\Models\Author;
use App\Models\User;
use App\Rules\UniqueNameForOwner;
use Illuminate\Support\Facades\Validator;

it('fails when the owner already has the name, whatever its case', function (string $name) {
    $owner = User::factory()->create();
    Author::factory()->for($owner, 'creator')->create(['name' => 'Albert Einstein']);

    $validator = Validator::make(['name' => $name], ['name' => new UniqueNameForOwner(Author::class, $owner->id)]);

    expect($validator->errors()->get('name'))->toBe(['The name has already been taken.']);
})->with([
    'same case' => 'Albert Einstein',
    'lower case' => 'albert einstein',
    'mixed case' => 'ALBERT einstein',
]);

it('passes when only another owner has the name', function () {
    $owner = User::factory()->create();
    Author::factory()->create(['name' => 'Albert Einstein']);

    $validator = Validator::make(['name' => 'Albert Einstein'], ['name' => new UniqueNameForOwner(Author::class, $owner->id)]);

    expect($validator->passes())->toBeTrue();
});

it('passes when the name belongs to the record being renamed', function () {
    $owner = User::factory()->create();
    $author = Author::factory()->for($owner, 'creator')->create(['name' => 'albert einstein']);

    $validator = Validator::make(
        ['name' => 'Albert Einstein'],
        ['name' => new UniqueNameForOwner(Author::class, $owner->id, ignore: $author)],
    );

    expect($validator->passes())->toBeTrue();
});

it('leaves a value that is not a string to the other rules', function () {
    $owner = User::factory()->create();

    $validator = Validator::make(['name' => ['Albert Einstein']], ['name' => new UniqueNameForOwner(Author::class, $owner->id)]);

    expect($validator->passes())->toBeTrue();
});
