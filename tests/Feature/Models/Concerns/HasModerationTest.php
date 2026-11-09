<?php

use App\Enums\ModerationStatus;
use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;

it('starts a new record as pending', function (string $model) {
    $record = $model::factory()->create();

    expect($record)
        ->status->toBe(ModerationStatus::Pending)
        ->isPending()->toBeTrue()
        ->isApproved()->toBeFalse()
        ->isRejected()->toBeFalse();
    expect($record->fresh()->status)->toBe(ModerationStatus::Pending);
})->with([Author::class, Category::class, Quote::class]);

it('approves the record as the given admin, now', function () {
    $this->freezeSecond();
    $admin = User::factory()->admin()->create();
    $author = Author::factory()->rejected(reason: 'Misspelled.')->create();

    $author->markAsApprovedBy($admin);

    expect($author)
        ->isApproved()->toBeTrue()
        ->moderated_by->toBe($admin->id)
        ->moderated_at->toEqual(now())
        ->rejection_reason->toBeNull();
});

it('rejects the record as the given admin, now, with the reason', function () {
    $this->freezeSecond();
    $admin = User::factory()->admin()->create();
    $author = Author::factory()->create();

    $author->markAsRejectedBy($admin, 'Misspelled.');

    expect($author)
        ->isRejected()->toBeTrue()
        ->moderated_by->toBe($admin->id)
        ->moderated_at->toEqual(now())
        ->rejection_reason->toBe('Misspelled.');
});

it('rejects the record without a reason', function () {
    $author = Author::factory()->create();

    $author->markAsRejectedBy(User::factory()->admin()->create());

    expect($author)
        ->isRejected()->toBeTrue()
        ->rejection_reason->toBeNull();
});

it('leaves saving the decision to the caller', function () {
    $author = Author::factory()->create();

    $author->markAsApprovedBy(User::factory()->admin()->create());

    expect($author->isDirty(['status', 'moderated_by', 'moderated_at']))->toBeTrue();
    expect($author->fresh()->isPending())->toBeTrue();
});

it('links the record to the admin who moderated it', function () {
    $admin = User::factory()->admin()->create();
    $author = Author::factory()->approved($admin)->create();

    expect($author->moderator->is($admin))->toBeTrue();
});

it('scopes the query to pending, approved or rejected records', function () {
    $pending = Author::factory()->create();
    $approved = Author::factory()->approved()->create();
    $rejected = Author::factory()->rejected()->create();

    expect(Author::query()->pending()->get()->modelKeys())->toBe([$pending->id]);
    expect(Author::query()->approved()->get()->modelKeys())->toBe([$approved->id]);
    expect(Author::query()->rejected()->get()->modelKeys())->toBe([$rejected->id]);
});
