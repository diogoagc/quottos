<?php

use App\Models\User;

describe('destroy', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->postJson(route('auth.logout-all'));

        $response->assertUnauthorized();
    });

    it('revokes every token of the user, including the one used for the request', function () {
        $user = User::factory()->create();
        $token = $user->createToken('auth_token')->plainTextToken;
        $user->createToken('other_device');

        $response = $this->withToken($token)->postJson(route('auth.logout-all'));

        $response->assertOk()->assertJsonPath('message', 'Logged out of all devices.');
        expect($user->tokens()->exists())->toBeFalse();
    });

    it('keeps the tokens of other users', function () {
        $user = User::factory()->create();
        $token = $user->createToken('auth_token')->plainTextToken;
        $otherUser = User::factory()->create();
        $otherUser->createToken('auth_token');

        $response = $this->withToken($token)->postJson(route('auth.logout-all'));

        $response->assertOk();
        expect($otherUser->tokens()->count())->toBe(1);
    });
});
