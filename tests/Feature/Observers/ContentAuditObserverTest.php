<?php

use App\Models\AuditLog;
use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;

/**
 * The audit entries of the record, oldest first.
 *
 * @return list<array{event: string, actor_id: string|null, properties: array<string, mixed>|null}>
 */
function auditTrailOf(Quote|Author|Category $subject): array
{
    return AuditLog::query()
        ->where('subject_type', $subject->getMorphClass())
        ->where('subject_id', $subject->getKey())
        ->oldest()
        ->get()
        ->map(fn (AuditLog $entry): array => [
            'event' => $entry->event,
            'actor_id' => $entry->actor_id,
            'properties' => $entry->properties,
        ])
        ->all();
}

it('audits the creation of a quote, an author and a category, credited to their creator', function () {
    $user = actingAsUser();

    $this->postJson(route('authors.store'), ['name' => 'Albert Einstein'])->assertCreated();
    $this->postJson(route('categories.store'), ['name' => 'Science'])->assertCreated();
    $author = Author::query()->sole();
    $this->postJson(route('quotes.store'), ['content' => 'Imagination is more important than knowledge.', 'author_id' => $author->id])->assertCreated();

    expect(auditTrailOf($author))->toBe([['event' => 'author.created', 'actor_id' => $user->id, 'properties' => null]])
        ->and(auditTrailOf(Category::query()->sole()))->toBe([['event' => 'category.created', 'actor_id' => $user->id, 'properties' => null]])
        ->and(auditTrailOf(Quote::query()->sole()))->toBe([['event' => 'quote.created', 'actor_id' => $user->id, 'properties' => null]]);
});

it('audits an edit with the names of the changed attributes, never their values', function () {
    $user = actingAsUser();
    $author = Author::factory()->for($user, 'creator')->create(['name' => 'Albert Einstien']);

    $this->patchJson(route('authors.update', $author), ['name' => 'Albert Einstein'])->assertOk();

    expect(auditTrailOf($author)[1])->toBe([
        'event' => 'author.edited',
        'actor_id' => $user->id,
        'properties' => ['revision' => 2, 'changed' => ['name']],
    ]);
    expect(json_encode(auditTrailOf($author)))->not->toContain('Einstein');
});

it('audits the moderation reset an edit causes on approved content', function () {
    $user = actingAsUser();
    $quote = Quote::factory()->for($user, 'creator')->approved()->create();

    $this->patchJson(route('quotes.update', $quote), ['content' => 'To be, or not to be.'])->assertOk();

    expect(array_slice(auditTrailOf($quote), 1))->toBe([
        ['event' => 'quote.edited', 'actor_id' => $user->id, 'properties' => ['revision' => 2, 'changed' => ['content']]],
        ['event' => 'quote.moderation_reset', 'actor_id' => $user->id, 'properties' => ['from' => 'approved', 'revision' => 2]],
    ]);
});

it('audits an approval and a rejection, credited to the admin', function () {
    $approved = Quote::factory()->create();
    $rejected = Category::factory()->create();
    $admin = actingAsAdmin();

    $this->putJson(route('quotes.moderation.update', $approved), ['status' => 'approved', 'revision' => 1])->assertOk();
    $this->putJson(route('categories.moderation.update', $rejected), ['status' => 'rejected', 'revision' => 1, 'rejection_reason' => 'Too vague.'])->assertOk();

    expect(auditTrailOf($approved)[1])->toBe([
        'event' => 'quote.approved',
        'actor_id' => $admin->id,
        'properties' => ['revision' => 1],
    ]);
    expect(auditTrailOf($rejected)[1])->toBe([
        'event' => 'category.rejected',
        'actor_id' => $admin->id,
        'properties' => ['revision' => 1, 'rejection_reason' => 'Too vague.'],
    ]);
});

it('audits an explicit deletion, and keeps the entries of the deleted record', function () {
    $user = actingAsUser();
    $quote = Quote::factory()->for($user, 'creator')->create();

    $this->deleteJson(route('quotes.destroy', $quote))->assertNoContent();

    expect(array_column(auditTrailOf($quote), 'event'))->toBe(['quote.created', 'quote.deleted']);
});

it('records nothing for a save that changes neither the content nor the moderation', function () {
    $author = Author::factory()->create();

    $author->touch();

    expect(array_column(auditTrailOf($author), 'event'))->toBe(['author.created']);
});
