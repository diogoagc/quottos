<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Create a user and issue their first access token.
 *
 * The password is stored as given; the model's `hashed` cast hashes it on save.
 *
 * The new user's email isn't verified yet. The `Registered` event makes Laravel email them a verification link
 * (`SendEmailVerificationNotification`). The email is sent during the request, so a mailer that fails is reported
 * instead of thrown: the account already exists, and without its token the user couldn't ask for a new link.
 *
 * Two requests with the same email can both pass the `unique` rule before either one is saved. The second one then
 * hits the unique index, and gets the rule's 422 instead of a 500.
 */
final class RegisterUser
{
    /**
     * @param  array{name: string, email: string, password: string}  $data
     * @return array{user: User, token: string}
     *
     * @throws ValidationException
     */
    public function handle(array $data): array
    {
        try {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'email']),
            ]);
        }

        rescue(fn () => event(new Registered($user)));

        return [
            'user' => $user,
            'token' => $user->createToken('auth_token')->plainTextToken,
        ];
    }
}
