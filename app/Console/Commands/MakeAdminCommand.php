<?php

namespace App\Console\Commands;

use App\Actions\User\PromoteUserToAdmin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

#[Signature('app:make-admin {email : The email of the registered user to promote}')]
#[Description('Grant admin rights to an existing user')]
class MakeAdminCommand extends Command
{
    /**
     * Execute the console command. Emails are stored in lowercase, so `Jane@Example.com` finds `jane@example.com`.
     */
    public function handle(PromoteUserToAdmin $promoteUserToAdmin): int
    {
        $email = Str::lower($this->argument('email'));

        try {
            $promoted = $promoteUserToAdmin->handle($email);
        } catch (ModelNotFoundException) {
            $this->components->error("No user found with the email [{$email}].");

            return self::FAILURE;
        }

        $this->components->info($promoted
            ? "User [{$email}] is now an admin."
            : "User [{$email}] is already an admin.");

        return self::SUCCESS;
    }
}
