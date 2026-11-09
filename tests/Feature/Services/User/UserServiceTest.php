<?php

use App\Dtos\User\UpdateUserDto;
use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use App\Services\User\UserService;
use Illuminate\Validation\ValidationException;

describe('restore', function () {
    it('restores a deleted account with the quotes, authors and categories deleted with it', function () {
        $user = User::factory()->create();
        $author = Author::factory()->for($user, 'creator')->create();
        $category = Category::factory()->for($user, 'creator')->create();
        $quote = Quote::factory()->for($user, 'creator')->for($author)->hasAttached($category)->create();
        app(UserService::class)->delete($user);

        app(UserService::class)->restore($user);

        foreach ([$user, $author, $category, $quote] as $model) {
            $this->assertNotSoftDeleted($model);
        }
        expect($quote->categories()->pluck('categories.id')->all())->toBe([$category->id]);
    });

    it('leaves deleted the content that was deleted at another time', function () {
        $user = User::factory()->create();
        $hiddenEarlier = Quote::factory()->for($user, 'creator')->create();
        $hiddenEarlier->delete();
        $this->travel(1)->minute();
        $deletedWithAccount = Quote::factory()->for($user, 'creator')->create();
        app(UserService::class)->delete($user);

        app(UserService::class)->restore($user);

        $this->assertNotSoftDeleted($deletedWithAccount);
        $this->assertSoftDeleted($hiddenEarlier);
    });

    it('cannot bring back a quote the user deleted permanently before deleting the account', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create();
        $this->deleteJson(route('quotes.destroy', $quote))->assertNoContent();
        app(UserService::class)->delete($user);

        app(UserService::class)->restore($user);

        $this->assertNotSoftDeleted($user);
        $this->assertModelMissing($quote);
    });
});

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
