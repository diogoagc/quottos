<?php

use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

describe('show', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->getJson(route('auth.me'));

        $response->assertUnauthorized();
    });

    it('returns the authenticated user without the password', function () {
        $user = actingAsUser();

        $response = $this->getJson(route('auth.me'));

        $response->assertOk()
            ->assertJsonPath('data.id', (string) $user->id)
            ->assertJsonPath('data.attributes.email', $user->email)
            ->assertJsonMissingPath('data.attributes.password');
    });
});

describe('update', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->patchJson(route('auth.me.update'), ['name' => 'Ada Lovelace']);

        $response->assertUnauthorized();
    });

    it('updates the name and email of the user', function () {
        $user = actingAsUser();

        $response = $this->patchJson(route('auth.me.update'), [
            'name' => 'Ada Lovelace',
            'email' => 'ada@lovelace.test',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.attributes.name', 'Ada Lovelace')
            ->assertJsonPath('data.attributes.email', 'ada@lovelace.test');
        expect($user->fresh())
            ->name->toBe('Ada Lovelace')
            ->email->toBe('ada@lovelace.test');
    });

    it('asks the user to verify a new email address before using the API again', function () {
        Notification::fake();
        $user = actingAsUser();

        $response = $this->patchJson(route('auth.me.update'), ['email' => 'ada@lovelace.test']);

        $response->assertOk()->assertJsonPath('data.attributes.email_verified_at', null);
        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->getJson(route('quotes.index'))->assertForbidden();
    });

    it('keeps the email verified when only the name changes', function () {
        Notification::fake();
        $user = actingAsUser();

        $response = $this->patchJson(route('auth.me.update'), ['name' => 'Ada Lovelace', 'email' => $user->email]);

        $response->assertOk();
        expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
        Notification::assertNothingSent();
    });

    it('lowercases the email', function () {
        $user = actingAsUser();

        $response = $this->patchJson(route('auth.me.update'), ['email' => 'Ada@Lovelace.TEST']);

        $response->assertOk();
        expect($user->fresh()->email)->toBe('ada@lovelace.test');
    });

    it('lets the user send back their current email', function () {
        $user = actingAsUser();

        $response = $this->patchJson(route('auth.me.update'), ['email' => $user->email]);

        $response->assertOk();
    });

    it('ignores the admin flag, so a user cannot promote themselves', function () {
        $user = actingAsUser();

        $response = $this->patchJson(route('auth.me.update'), ['name' => 'Ada Lovelace', 'is_admin' => true]);

        $response->assertOk()->assertJsonPath('data.attributes.is_admin', false);
        expect($user->fresh())
            ->name->toBe('Ada Lovelace')
            ->isAdmin()->toBeFalse();
    });

    it('returns 422 when another user already has the email, whatever its case', function () {
        User::factory()->create(['email' => 'ada@lovelace.test']);
        $user = actingAsUser();
        $originalEmail = $user->email;

        $response = $this->patchJson(route('auth.me.update'), ['email' => 'ADA@lovelace.test']);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['email' => 'The email has already been taken.']);
        expect($user->fresh()->email)->toBe($originalEmail);
    });

    it('returns 422 when a field is invalid', function (string $field, mixed $value, string $message) {
        actingAsUser();

        $response = $this->patchJson(route('auth.me.update'), [$field => $value]);

        $response->assertUnprocessable()->assertJsonApiValidationErrors([$field => $message]);
    })->with([
        'name that is not a string' => ['name', ['Ada'], 'The name field must be a string.'],
        'name longer than 255 characters' => ['name', str_repeat('a', 256), 'The name field must not be greater than 255 characters.'],
        'email that is not an email' => ['email', 'not-an-email', 'The email field must be a valid email address.'],
        'email longer than 255 characters' => ['email', str_repeat('a', 50).'@'.str_repeat('b', 200).'.test', 'The email field must not be greater than 255 characters.'],
    ]);
});

describe('destroy', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->deleteJson(route('auth.me.destroy'), ['password' => 'secret']);

        $response->assertUnauthorized();
    });

    it('soft deletes the account and deletes all of its tokens when the password is correct', function () {
        $user = User::factory()->create(['password' => 'secret']);
        $token = $user->createToken('auth_token')->plainTextToken;
        $user->createToken('other_device');

        $response = $this->withToken($token)->deleteJson(route('auth.me.destroy'), ['password' => 'secret']);

        $response->assertNoContent();
        $this->assertSoftDeleted($user);
        $this->assertDatabaseEmpty('personal_access_tokens');
    });

    it('soft deletes the account\'s quotes, authors and categories with the account\'s deletion date', function () {
        $this->freezeSecond();
        $user = Sanctum::actingAs(User::factory()->create(['password' => 'secret']));
        $author = Author::factory()->for($user, 'creator')->create();
        $category = Category::factory()->for($user, 'creator')->create();
        $quote = Quote::factory()->for($user, 'creator')->for($author)->hasAttached($category)->create();
        $othersQuote = Quote::factory()->published()->create();

        $response = $this->deleteJson(route('auth.me.destroy'), ['password' => 'secret']);

        $response->assertNoContent();
        foreach ([$user, $author, $category, $quote] as $model) {
            expect($model::withTrashed()->find($model->getKey())->deleted_at)->toEqual(now());
        }
        $this->assertNotSoftDeleted($othersQuote);
        $this->assertDatabaseCount('category_quote', 1);
    });

    it('hides the deleted account\'s content from the API', function () {
        $user = User::factory()->create(['password' => 'secret']);
        $quote = Quote::factory()->for($user, 'creator')->published()->create();
        $this->actingAs($user, 'sanctum')->deleteJson(route('auth.me.destroy'), ['password' => 'secret'])->assertNoContent();
        $this->app['auth']->forgetGuards();
        actingAsAdmin();

        $this->getJson(route('quotes.random'))->assertNotFound();
        $this->getJson(route('quotes.index'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(route('quotes.show', $quote))->assertNotFound();
        $this->getJson(route('authors.show', $quote->author_id))->assertNotFound();
    });

    it('keeps the deleted account\'s email taken', function () {
        $user = User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret']);
        $this->actingAs($user, 'sanctum')->deleteJson(route('auth.me.destroy'), ['password' => 'secret'])->assertNoContent();
        $this->app['auth']->forgetGuards();

        $response = $this->postJson(route('auth.register'), [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'secret',
            'password_confirmation' => 'secret',
        ]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['email' => 'The email has already been taken.']);
    });

    it('lets an admin delete their account while another admin remains', function () {
        $admin = Sanctum::actingAs(User::factory()->admin()->create(['password' => 'secret']));
        User::factory()->admin()->create();

        $response = $this->deleteJson(route('auth.me.destroy'), ['password' => 'secret']);

        $response->assertNoContent();
        $this->assertSoftDeleted($admin);
    });

    it('returns 409 when the last admin deletes their account', function () {
        $admin = Sanctum::actingAs(User::factory()->admin()->create(['password' => 'secret']));

        $response = $this->deleteJson(route('auth.me.destroy'), ['password' => 'secret']);

        $response->assertConflict()
            ->assertJsonPath('errors.0.detail', 'The last admin cannot be deleted.');
        $this->assertModelExists($admin);
    });

    it('returns 422 when the password is wrong', function () {
        $user = Sanctum::actingAs(User::factory()->create(['password' => 'secret']));

        $response = $this->deleteJson(route('auth.me.destroy'), ['password' => 'wrong']);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['password' => 'The password is incorrect.']);
        $this->assertModelExists($user);
    });

    it('returns 422 when the password is invalid', function (mixed $password, string $message) {
        $user = Sanctum::actingAs(User::factory()->create(['password' => 'secret']));

        $response = $this->deleteJson(route('auth.me.destroy'), ['password' => $password]);

        $response->assertUnprocessable()->assertJsonApiValidationErrors(['password' => $message]);
        $this->assertModelExists($user);
    })->with([
        'missing' => [null, 'The password field is required.'],
        'not a string' => [['secret'], 'The password field must be a string.'],
    ]);

    it('returns 429 after 5 attempts in a minute', function () {
        Sanctum::actingAs(User::factory()->create(['password' => 'secret']));

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->deleteJson(route('auth.me.destroy'), ['password' => 'wrong']);
        }

        $response = $this->deleteJson(route('auth.me.destroy'), ['password' => 'wrong']);

        $response->assertTooManyRequests();
    });
});
