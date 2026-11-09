<?php

use App\Models\Quote;
use App\Models\QuoteServe;
use App\Models\User;
use App\Services\User\UserService;

it('keeps the serves of a quote deleted permanently, without the quote', function () {
    $user = actingAsUser();
    $quote = Quote::factory()->for($user, 'creator')->create();
    $serve = QuoteServe::factory()->for($quote)->create();

    $this->deleteJson(route('quotes.destroy', $quote))->assertNoContent();

    expect($serve->fresh()->quote_id)->toBeNull();
});

it('keeps the quote and the user of a serve when the account is deleted', function () {
    $user = User::factory()->create();
    $quote = Quote::factory()->for($user, 'creator')->published()->create();
    $serve = QuoteServe::factory()->for($quote)->for($user)->create();

    app(UserService::class)->delete($user);

    expect($serve->fresh())
        ->quote_id->toBe($quote->id)
        ->user_id->toBe($user->id)
        ->and($serve->fresh()->quote->is($quote))->toBeTrue()
        ->and($serve->fresh()->user->is($user))->toBeTrue();
});
