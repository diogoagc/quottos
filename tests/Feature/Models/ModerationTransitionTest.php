<?php

use App\Enums\ModerationStatus;
use App\Models\ModerationTransition;
use App\Models\Quote;

it('refuses to change a recorded transition', function () {
    $transition = ModerationTransition::factory()->create();

    $update = fn (): bool => $transition->update(['to_status' => ModerationStatus::Rejected]);

    expect($update)->toThrow(LogicException::class, 'Moderation transitions are immutable.');
    expect($transition->fresh()->to_status)->toBe(ModerationStatus::Approved);
});

it('refuses to delete a recorded transition', function () {
    $transition = ModerationTransition::factory()->create();

    $delete = fn (): ?bool => $transition->delete();

    expect($delete)->toThrow(LogicException::class, 'Moderation transitions are immutable.');
    $this->assertModelExists($transition);
});

it('keeps the microseconds of the moment it was recorded, and has no update date', function () {
    $this->travelTo('2026-01-01 10:00:00.123456');

    $transition = ModerationTransition::factory()->create();

    expect($transition->fresh()->created_at->format('Y-m-d H:i:s.u'))->toBe('2026-01-01 10:00:00.123456');
    expect($transition->getAttributes())->not->toHaveKey('updated_at');
});

it('belongs to the record whose status changed', function () {
    $quote = Quote::factory()->create();

    $transition = $quote->moderationTransitions()->sole();

    expect($transition->subject->is($quote))->toBeTrue();
});
