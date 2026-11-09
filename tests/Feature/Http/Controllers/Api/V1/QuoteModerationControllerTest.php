<?php

use App\Enums\ModerationStatus;
use App\Models\Quote;
use Illuminate\Support\Str;

describe('update', function () {
    it('returns 401 when no token is provided', function () {
        $quote = Quote::factory()->create();

        $response = $this->putJson(route('quotes.moderation.update', $quote), ['status' => 'approved', 'revision' => 1]);

        $response->assertUnauthorized();
        expect($quote->fresh()->isPending())->toBeTrue();
    });

    it('approves a quote for an admin', function () {
        $this->travelTo('2026-01-01 10:00:00');
        $admin = actingAsAdmin();
        $quote = Quote::factory()->create();

        $response = $this->putJson(route('quotes.moderation.update', $quote), ['status' => 'approved', 'revision' => 1]);

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'approved')
            ->assertJsonPath('data.attributes.rejection_reason', null)
            ->assertJsonPath('data.attributes.moderated_at', '2026-01-01T10:00:00.000000Z');
        expect($quote->fresh())
            ->status->toBe(ModerationStatus::Approved)
            ->moderated_by->toBe($admin->id)
            ->moderated_at->toEqual(now());
    });

    it('rejects a quote with a reason for an admin', function () {
        $admin = actingAsAdmin();
        $quote = Quote::factory()->create();

        $response = $this->putJson(route('quotes.moderation.update', $quote), [
            'status' => 'rejected',
            'revision' => 1,
            'rejection_reason' => 'This quote is misattributed.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'rejected')
            ->assertJsonPath('data.attributes.rejection_reason', 'This quote is misattributed.');
        expect($quote->fresh())
            ->status->toBe(ModerationStatus::Rejected)
            ->moderated_by->toBe($admin->id)
            ->rejection_reason->toBe('This quote is misattributed.');
    });

    it('rejects a quote without a reason', function () {
        actingAsAdmin();
        $quote = Quote::factory()->create();

        $response = $this->putJson(route('quotes.moderation.update', $quote), ['status' => 'rejected', 'revision' => 1]);

        $response->assertOk()->assertJsonPath('data.attributes.status', 'rejected');
        expect($quote->fresh())
            ->isRejected()->toBeTrue()
            ->rejection_reason->toBeNull();
    });

    it('returns 403 when the user is not an admin, even for their own quote', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create();

        $response = $this->putJson(route('quotes.moderation.update', $quote), ['status' => 'approved', 'revision' => 1]);

        $response->assertForbidden();
        expect($quote->fresh()->isPending())->toBeTrue();
    });

    it('returns 404 when the quote does not exist', function () {
        actingAsAdmin();

        $response = $this->putJson(route('quotes.moderation.update', (string) Str::uuid7()), ['status' => 'approved', 'revision' => 1]);

        $response->assertNotFound();
    });

    it('approves the current revision of a quote that was edited before', function () {
        actingAsAdmin();
        $quote = Quote::factory()->create();
        $quote->update(['content' => 'To be, or not to be.']);

        $response = $this->putJson(route('quotes.moderation.update', $quote), ['status' => 'approved', 'revision' => 2]);

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'approved')
            ->assertJsonPath('data.attributes.revision', 2);
    });

    it('returns 409 when the quote was edited after the reviewed revision', function (array $decision) {
        actingAsAdmin();
        $quote = Quote::factory()->create(['content' => 'To be, or not to bee.']);
        $quote->update(['content' => 'To be, or not to be.']);

        $response = $this->putJson(route('quotes.moderation.update', $quote), [...$decision, 'revision' => 1]);

        $response->assertConflict()
            ->assertJsonPath('errors.0.detail', 'This quote has changed since revision 1. Review revision 2 before moderating it.');
        expect($quote->fresh())
            ->isPending()->toBeTrue()
            ->moderated_by->toBeNull();
    })->with([
        'approval' => [['status' => 'approved']],
        'rejection' => [['status' => 'rejected', 'rejection_reason' => 'Misattributed.']],
    ]);

    it('returns 409 when the quote is no longer pending', function (string $factoryState, string $status) {
        actingAsAdmin();
        $quote = Quote::factory()->{$factoryState}()->create();

        $response = $this->putJson(route('quotes.moderation.update', $quote), ['status' => 'rejected', 'revision' => 1]);

        $response->assertConflict()
            ->assertJsonPath('errors.0.detail', "Only a pending quote can be moderated, and this one is {$status}.");
        expect($quote->fresh()->status->value)->toBe($status);
    })->with([
        'approved' => ['approved', 'approved'],
        'rejected' => ['rejected', 'rejected'],
    ]);

    it('returns 422 when the decision is invalid', function (array $body, string $field, string $message) {
        actingAsAdmin();
        $quote = Quote::factory()->create();

        $response = $this->putJson(route('quotes.moderation.update', $quote), $body);

        $response->assertUnprocessable()->assertJsonApiValidationErrors([$field => $message]);
        expect($quote->fresh()->isPending())->toBeTrue();
    })->with([
        'missing revision' => [['status' => 'approved'], 'revision', 'The revision field is required.'],
        'revision that is not an integer' => [['status' => 'approved', 'revision' => 'latest'], 'revision', 'The revision field must be an integer.'],
        'revision below 1' => [['status' => 'approved', 'revision' => 0], 'revision', 'The revision field must be at least 1.'],
        'missing status' => [[], 'status', 'The status field is required.'],
        'pending status' => [['status' => 'pending'], 'status', 'The selected status is invalid.'],
        'unknown status' => [['status' => 'validated'], 'status', 'The selected status is invalid.'],
        'reason with an approval' => [['status' => 'approved', 'rejection_reason' => 'Nope.'], 'rejection_reason', 'The rejection reason field is prohibited unless status is in rejected.'],
        'reason that is not a string' => [['status' => 'rejected', 'rejection_reason' => ['Nope.']], 'rejection_reason', 'The rejection reason field must be a string.'],
        'reason longer than 1000 characters' => [['status' => 'rejected', 'rejection_reason' => str_repeat('a', 1001)], 'rejection_reason', 'The rejection reason field must not be greater than 1000 characters.'],
    ]);
});
