<?php

namespace App\Console\Commands;

use App\Services\User\UserService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('app:make-admin {email : The email of the registered user to promote}')]
#[Description('Grant admin rights to an existing user')]
class MakeAdminCommand extends Command
{
    /**
     * Execute the console command. Emails are stored in lowercase, so `Jane@Example.com` finds `jane@example.com`.
     */
    public function handle(UserService $userService): int
    {
        $email = Str::lower($this->argument('email'));

        $user = $userService->findByEmail($email);

        if ($user === null) {
            $this->components->error("No user found with the email [{$email}].");

            return self::FAILURE;
        }

        if ($user->isAdmin()) {
            $this->components->info("User [{$email}] is already an admin.");

            return self::SUCCESS;
        }

        $userService->promoteToAdmin($user);

        $this->components->info("User [{$email}] is now an admin.");

        return self::SUCCESS;
    }
}
