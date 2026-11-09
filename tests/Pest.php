<?php

use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\Assert as PHPUnit;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests boot the application and migrate the database the first time a test uses it.
| Unit tests (tests/Unit) and architecture tests (tests/Arch) run without the framework.
|
*/

pest()->extend(TestCase::class)
    ->use(LazilyRefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Response Assertions
|--------------------------------------------------------------------------
|
| The API renders errors as JSON:API error objects, which Laravel's assertJsonValidationErrors() can't read.
|
*/

/**
 * Assert that the response has a JSON:API validation error with exactly this message for each field.
 *
 * Fields use dot notation, as in Laravel's validation rules. `categories.0` matches the body pointer `/categories/0`,
 * and `filter.name` matches the query parameter `filter[name]`.
 *
 * @param  array<string, string>  $errors
 */
TestResponse::macro('assertJsonApiValidationErrors', function (array $errors): TestResponse {
    /** @var TestResponse<Response> $this */
    $actualErrors = collect($this->json('errors'));

    foreach ($errors as $field => $message) {
        $pointer = '/'.str_replace('.', '/', $field);
        $parameter = Str::of($field)->explode('.')->reduce(
            fn (?string $name, string $segment): string => $name === null ? $segment : "{$name}[{$segment}]",
        );

        $hasError = $actualErrors->contains(fn (array $error): bool => ($error['detail'] ?? null) === $message
            && in_array($error['source']['pointer'] ?? $error['source']['parameter'] ?? null, [$pointer, $parameter], true));

        PHPUnit::assertTrue(
            $hasError,
            "Failed to find the validation error [{$message}] for [{$field}] in:\n".json_encode($actualErrors, JSON_PRETTY_PRINT),
        );
    }

    return $this;
});

/**
 * Assert that the response has the security headers of a response that isn't an HTML page.
 */
TestResponse::macro('assertSecurityHeaders', function (): TestResponse {
    /** @var TestResponse<Response> $this */
    return $this->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
*/

/**
 * Authenticate the next requests as a new regular user, the way a Sanctum token would.
 */
function actingAsUser(): User
{
    $user = User::factory()->create();

    Sanctum::actingAs($user);

    return $user;
}

/**
 * Authenticate the next requests as a new user who hasn't verified their email address yet.
 */
function actingAsUnverifiedUser(): User
{
    $user = User::factory()->unverified()->create();

    Sanctum::actingAs($user);

    return $user;
}

/**
 * The link the verification email gives the user, built the same way as for the real email.
 */
function verificationUrl(User $user): string
{
    return call_user_func(VerifyEmail::$createUrlCallback, $user);
}

/**
 * Give the user this many authors, categories and quotes, quickly: without model events (and so without a moderation
 * history), with numbered names, and with every quote by the user's first author.
 */
function ownContent(User $user, int $authors = 0, int $categories = 0, int $quotes = 0): void
{
    $authorIds = Author::factory()->count($authors)->for($user, 'creator')
        ->sequence(fn (Sequence $sequence): array => ['name' => "Author {$sequence->index}", 'slug' => "author-{$sequence->index}"])
        ->createQuietly()
        ->modelKeys();

    Category::factory()->count($categories)->for($user, 'creator')
        ->sequence(fn (Sequence $sequence): array => ['name' => "Category {$sequence->index}", 'slug' => "category-{$sequence->index}"])
        ->createQuietly();

    Quote::factory()->count($quotes)->for($user, 'creator')
        ->state(['author_id' => $authorIds[0] ?? null])
        ->createQuietly();
}

/**
 * Authenticate the next requests as a new admin, the way a Sanctum token would.
 */
function actingAsAdmin(): User
{
    $admin = User::factory()->admin()->create();

    Sanctum::actingAs($admin);

    return $admin;
}
