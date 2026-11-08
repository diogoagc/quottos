<?php

namespace App\Services\User;

use App\Models\User;
use App\Repositories\User\UserRepository;

final class UserService
{
    public function __construct(
        private readonly UserRepository $userRepository
    ) {}

    public function findByEmail(string $email): ?User
    {
        return $this->userRepository->findByEmail($email);
    }

    public function promoteToAdmin(User $user): void
    {
        $this->userRepository->promoteToAdmin($user);
    }
}
