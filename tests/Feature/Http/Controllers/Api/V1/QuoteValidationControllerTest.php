<?php

use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Str;

describe('store', function () {
    it('returns 401 when no token is provided', function () {
        $quote = Quote::factory()->create();

        $response = $this->postJson(route('quotes.validation.store', $quote));

        $response->assertUnauthorized();
        expect($quote->fresh()->isValidated())->toBeFalse();
    });

    it('validates a quote for an admin', function () {
        $this->travelTo('2026-01-01 10:00:00');
        $admin = actingAsAdmin();
        $quote = Quote::factory()->create();

        $response = $this->postJson(route('quotes.validation.store', $quote));

        $response->assertOk()->assertJsonPath('data.attributes.is_validated', true);
        expect($quote->fresh())
            ->validated_by->toBe($admin->id)
            ->validated_at->toEqual(now());
    });

    it('keeps the first validator when the quote is already validated', function () {
        actingAsAdmin();
        $firstValidator = User::factory()->admin()->create();
        $quote = Quote::factory()->validated($firstValidator)->create(['validated_at' => '2026-01-01 10:00:00']);

        $response = $this->postJson(route('quotes.validation.store', $quote));

        $response->assertOk()->assertJsonPath('data.attributes.is_validated', true);
        expect($quote->fresh())
            ->validated_by->toBe($firstValidator->id)
            ->validated_at->toEqual(now()->parse('2026-01-01 10:00:00'));
    });

    it('returns 403 when the user is not an admin, even for their own quote', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create();

        $response = $this->postJson(route('quotes.validation.store', $quote));

        $response->assertForbidden();
        expect($quote->fresh()->isValidated())->toBeFalse();
    });

    it('returns 404 when the quote does not exist', function () {
        actingAsAdmin();

        $response = $this->postJson(route('quotes.validation.store', (string) Str::uuid7()));

        $response->assertNotFound();
    });
});

describe('destroy', function () {
    it('returns 401 when no token is provided', function () {
        $quote = Quote::factory()->validated()->create();

        $response = $this->deleteJson(route('quotes.validation.destroy', $quote));

        $response->assertUnauthorized();
        expect($quote->fresh()->isValidated())->toBeTrue();
    });

    it('removes the validation of a quote for an admin', function () {
        actingAsAdmin();
        $quote = Quote::factory()->validated()->create();

        $response = $this->deleteJson(route('quotes.validation.destroy', $quote));

        $response->assertNoContent();
        expect($quote->fresh())
            ->validated_by->toBeNull()
            ->validated_at->toBeNull();
    });

    it('returns 403 when the user is not an admin, even for their own quote', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->validated()->create();

        $response = $this->deleteJson(route('quotes.validation.destroy', $quote));

        $response->assertForbidden();
        expect($quote->fresh()->isValidated())->toBeTrue();
    });

    it('returns 404 when the quote does not exist', function () {
        actingAsAdmin();

        $response = $this->deleteJson(route('quotes.validation.destroy', (string) Str::uuid7()));

        $response->assertNotFound();
    });
});
