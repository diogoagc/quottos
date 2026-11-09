<?php

use App\Enums\ModerationStatus;
use App\Models\Quote;
use Illuminate\Support\Str;

describe('update', function () {
    it('returns 401 when no token is provided', function () {
        $quote = Quote::factory()->create();

        $response = $this->putJson(route('quotes.moderation.update', $quote), ['status' => 'approved']);

        $response->assertUnauthorized();
        expect($quote->fresh()->isPending())->toBeTrue();
    });

    it('approves a quote for an admin', function () {
        $this->travelTo('2026-01-01 10:00:00');
        $admin = actingAsAdmin();
        $quote = Quote::factory()->create();

        $response = $this->putJson(route('quotes.moderation.update', $quote), ['status' => 'approved']);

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

        $response = $this->putJson(route('quotes.moderation.update', $quote), ['status' => 'rejected']);

        $response->assertOk()->assertJsonPath('data.attributes.status', 'rejected');
        expect($quote->fresh())
            ->isRejected()->toBeTrue()
            ->rejection_reason->toBeNull();
    });

    it('returns 403 when the user is not an admin, even for their own quote', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create();

        $response = $this->putJson(route('quotes.moderation.update', $quote), ['status' => 'approved']);

        $response->assertForbidden();
        expect($quote->fresh()->isPending())->toBeTrue();
    });

    it('returns 404 when the quote does not exist', function () {
        actingAsAdmin();

        $response = $this->putJson(route('quotes.moderation.update', (string) Str::uuid7()), ['status' => 'approved']);

        $response->assertNotFound();
    });

    it('returns 422 when the decision is invalid', function (array $body, string $field, string $message) {
        actingAsAdmin();
        $quote = Quote::factory()->create();

        $response = $this->putJson(route('quotes.moderation.update', $quote), $body);

        $response->assertUnprocessable()->assertJsonApiValidationErrors([$field => $message]);
        expect($quote->fresh()->isPending())->toBeTrue();
    })->with([
        'missing status' => [[], 'status', 'The status field is required.'],
        'pending status' => [['status' => 'pending'], 'status', 'The selected status is invalid.'],
        'unknown status' => [['status' => 'validated'], 'status', 'The selected status is invalid.'],
        'reason with an approval' => [['status' => 'approved', 'rejection_reason' => 'Nope.'], 'rejection_reason', 'The rejection reason field is prohibited unless status is in rejected.'],
        'reason that is not a string' => [['status' => 'rejected', 'rejection_reason' => ['Nope.']], 'rejection_reason', 'The rejection reason field must be a string.'],
        'reason longer than 1000 characters' => [['status' => 'rejected', 'rejection_reason' => str_repeat('a', 1001)], 'rejection_reason', 'The rejection reason field must not be greater than 1000 characters.'],
    ]);
});
