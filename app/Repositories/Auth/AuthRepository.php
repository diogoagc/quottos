<?php

namespace App\Repositories\Auth;

use App\Models\User;

final class AuthRepository
{
    /**
     * The password is stored as given; the model's `hashed` cast hashes it on save.
     *
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function register(array $data): User
    {
        return User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);
    }

    public function findByEmail(string $email): ?User
    {
        return User::query()
            ->where('email', $email)
            ->first();
    }
}
