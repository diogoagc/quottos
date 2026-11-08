<?php

use App\Dtos\User\UpdateUserDto;
use App\Models\User;
use App\Services\User\UserService;
use Illuminate\Validation\ValidationException;

/**
 * This call skips the request, so the duplicate email reaches the unique index the way it does when two requests race
 * past the `unique` rule.
 */
describe('update', function () {
    it('throws the unique rule\'s error on email when the index refuses a duplicate email', function () {
        User::factory()->create(['email' => 'ada@lovelace.test']);
        $user = User::factory()->create(['email' => 'alan@turing.test']);

        $update = fn (): User => app(UserService::class)->update($user, new UpdateUserDto(email: 'ada@lovelace.test'));

        expect($update)->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toBe(['email' => ['The email has already been taken.']]);
        });
        expect($user->fresh()->email)->toBe('alan@turing.test');
    });
});
