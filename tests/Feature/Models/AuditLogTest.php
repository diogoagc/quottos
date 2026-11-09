<?php

use App\Models\AuditLog;
use App\Models\Quote;

it('refuses to change a recorded entry', function () {
    $entry = AuditLog::factory()->create();

    $update = fn (): bool => $entry->update(['event' => 'quote.deleted']);

    expect($update)->toThrow(LogicException::class, 'Audit logs are append-only.');
    expect($entry->fresh()->event)->toBe('quote.created');
});

it('refuses to delete a recorded entry', function () {
    $entry = AuditLog::factory()->create();

    $delete = fn (): ?bool => $entry->delete();

    expect($delete)->toThrow(LogicException::class, 'Audit logs are append-only.');
    $this->assertModelExists($entry);
});

it('records an action on a subject, credited to the logged-in user', function () {
    $user = actingAsUser();
    $quote = Quote::factory()->create();

    $entry = AuditLog::record('quote.edited', $quote, ['revision' => 2]);

    expect($entry->fresh())
        ->actor_id->toBe($user->id)
        ->event->toBe('quote.edited')
        ->properties->toBe(['revision' => 2])
        ->and($entry->subject->is($quote))->toBeTrue();
});
