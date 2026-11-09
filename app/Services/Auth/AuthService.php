<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

final class AuthService
{
    /**
     * The password is stored as given; the model's `hashed` cast hashes it on save.
     *
     * The new user's email isn't verified yet. The `Registered` event makes Laravel email them a verification link
     * (`SendEmailVerificationNotification`).
     *
     * Two requests with the same email can both pass the `unique` rule before either one is saved. The second one then
     * hits the unique index, and gets the rule's 422 instead of a 500.
     *
     * @param  array{name: string, email: string, password: string}  $data
     * @return array{user: User, token: string}
     *
     * @throws ValidationException
     */
    public function register(array $data): array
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

        event(new Registered($user));

        return [
            'user' => $user,
            'token' => $this->issueToken($user),
        ];
    }

    /**
     * @param  array{email: string, password: string}  $credentials
     * @return array{user: User, token: string}
     *
     * @throws ValidationException
     */
    public function login(array $credentials): array
    {
        $user = User::query()
            ->where('email', $credentials['email'])
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        return [
            'user' => $user,
            'token' => $this->issueToken($user),
        ];
    }

    /**
     * Delete the token the user authenticated the current request with.
     */
    public function logout(User $user): void
    {
        $user->currentAccessToken()->delete();
    }

    /**
     * Delete every token of the user, including the one they authenticated the current request with.
     */
    public function logoutAllDevices(User $user): void
    {
        $user->tokens()->delete();
    }

    /**
     * Change the password and delete every token but the one the user authenticated the current request with,
     * so their other devices must log in again with the new password.
     *
     * The password is stored as given; the model's `hashed` cast hashes it on save.
     */
    public function updatePassword(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password): void {
            $user->update(['password' => $password]);

            $user->tokens()
                ->whereKeyNot($user->currentAccessToken()->getKey())
                ->delete();
        });
    }

    /**
     * Email the user a password reset token through the password broker.
     *
     * The broker's status is ignored on purpose: an unknown email and a token requested again within the broker's
     * throttle look the same as a sent one, so the response can't reveal which emails have an account.
     */
    public function sendPasswordResetToken(string $email): void
    {
        Password::sendResetLink(['email' => $email]);
    }

    /**
     * Set a new password with a token from the reset email and delete every access token, so each device must
     * log in again with the new password.
     *
     * The new password, the deleted access tokens and the used reset token are written in one transaction.
     * An unknown email and a wrong or expired token get the same error, so it can't reveal which emails have an account.
     *
     * @param  array{token: string, email: string, password: string}  $credentials
     *
     * @throws ValidationException
     */
    public function resetPassword(array $credentials): void
    {
        $status = DB::transaction(fn (): string => Password::reset(
            $credentials,
            function (User $user, string $password): void {
                $user->update(['password' => $password]);

                $user->tokens()->delete();

                event(new PasswordReset($user));
            },
        ));

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => [__(Password::INVALID_TOKEN)],
            ]);
        }
    }

    /**
     * Mark the user's email address as verified. An address that is already verified keeps its first date.
     */
    public function verifyEmail(User $user): void
    {
        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }
    }

    /**
     * Email the user a new verification link, unless their address is already verified.
     */
    public function sendEmailVerificationLink(User $user): void
    {
        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }
    }

    /**
     * Issue a new access token for the user and return its plain-text value.
     */
    private function issueToken(User $user): string
    {
        return $user->createToken('auth_token')->plainTextToken;
    }
}
