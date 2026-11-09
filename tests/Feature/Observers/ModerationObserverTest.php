<?php

use App\Enums\ModerationStatus;
use App\Models\Author;
use App\Models\Category;
use App\Models\ModerationTransition;
use App\Models\Quote;
use App\Models\User;

it('records the first status of a new record, credited to the logged-in user', function (string $model) {
    $user = actingAsUser();

    $record = $model::factory()->for($user, 'creator')->create();

    expect($record->moderationTransitions()->sole())
        ->from_status->toBeNull()
        ->to_status->toBe(ModerationStatus::Pending)
        ->actor_id->toBe($user->id)
        ->rejection_reason->toBeNull();
})->with([Author::class, Category::class, Quote::class]);

it('records an approval through the moderation endpoint, credited to the admin', function () {
    $quote = Quote::factory()->create();
    $admin = actingAsAdmin();

    $this->putJson(route('quotes.moderation.update', $quote), ['status' => 'approved', 'revision' => 1])->assertOk();

    expect($quote->moderationTransitions()->latest()->first())
        ->from_status->toBe(ModerationStatus::Pending)
        ->to_status->toBe(ModerationStatus::Approved)
        ->actor_id->toBe($admin->id);
});

it('records a rejection with its reason, credited to the admin', function () {
    $category = Category::factory()->create();
    $admin = actingAsAdmin();

    $this->putJson(route('categories.moderation.update', $category), [
        'status' => 'rejected',
        'revision' => 1,
        'rejection_reason' => 'Too vague.',
    ])->assertOk();

    expect($category->moderationTransitions()->latest()->first())
        ->from_status->toBe(ModerationStatus::Pending)
        ->to_status->toBe(ModerationStatus::Rejected)
        ->actor_id->toBe($admin->id)
        ->rejection_reason->toBe('Too vague.');
});

it('replays every status a record went through, in order', function () {
    $admin = User::factory()->admin()->create();
    $author = Author::factory()->create();

    $this->travel(1)->minute();
    $author->markAsApprovedBy($admin);
    $author->save();

    $this->travel(1)->minute();
    $author->forceFill(['status' => ModerationStatus::Pending])->save();

    $this->travel(1)->minute();
    $author->markAsRejectedBy($admin, 'Misspelled.');
    $author->save();

    $this->travel(1)->minute();
    $author->forceFill(['status' => ModerationStatus::Pending, 'rejection_reason' => null])->save();

    $transitions = $author->moderationTransitions()->oldest()->get()
        ->map(fn (ModerationTransition $transition): array => [
            $transition->from_status?->value,
            $transition->to_status->value,
            $transition->rejection_reason,
        ]);

    expect($transitions->all())->toBe([
        [null, 'pending', null],
        ['pending', 'approved', null],
        ['approved', 'pending', null],
        ['pending', 'rejected', 'Misspelled.'],
        ['rejected', 'pending', null],
    ]);
});

it('records nothing when an update keeps the status', function () {
    $author = Author::factory()->create();

    $author->update(['name' => 'Ada Lovelace']);

    expect($author->moderationTransitions()->count())->toBe(1);
});

it('records the reset to pending when an approved record is edited, credited to the editor', function () {
    $user = actingAsUser();
    $quote = Quote::factory()->for($user, 'creator')->approved()->create();

    $this->patchJson(route('quotes.update', $quote), ['content' => 'To be, or not to be.'])->assertOk();

    expect($quote->moderationTransitions()->latest()->first())
        ->from_status->toBe(ModerationStatus::Approved)
        ->to_status->toBe(ModerationStatus::Pending)
        ->actor_id->toBe($user->id);
});

it('credits nobody with a change that has no logged-in user', function () {
    $author = Author::factory()->create();

    expect($author->moderationTransitions()->sole()->actor_id)->toBeNull();
});

it('keeps the history of a deleted record', function () {
    $author = Author::factory()->create();

    $author->delete();

    expect(ModerationTransition::query()->where('subject_id', $author->id)->count())->toBe(1);
});
