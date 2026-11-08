<?php

use App\Models\User;
use App\Services\Auth\AuthService;
use Illuminate\Validation\ValidationException;

/**
 * This call skips the request, so the duplicate email reaches the unique index the way it does when two requests race
 * past the `unique` rule.
 */
describe('register', function () {
    it('throws the unique rule\'s error on email when the index refuses a duplicate email', function () {
        User::factory()->create(['email' => 'jane@example.com']);

        $register = fn (): array => app(AuthService::class)->register([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'secret',
        ]);

        expect($register)->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toBe(['email' => ['The email has already been taken.']]);
        });
        $this->assertDatabaseCount('users', 1);
    });
});
