<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Set a new password with a token from the reset email and delete every access token, so each device must log in
 * again with the new password.
 *
 * The new password, the deleted access tokens and the used reset token are written in one transaction.
 * An unknown email and a wrong or expired token get the same error, so it can't reveal which emails have an account.
 */
final class ResetPassword
{
    /**
     * @param  array{token: string, email: string, password: string}  $credentials
     *
     * @throws ValidationException
     */
    public function handle(array $credentials): void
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
}
