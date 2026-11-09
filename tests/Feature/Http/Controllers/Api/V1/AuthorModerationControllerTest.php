<?php

use App\Enums\ModerationStatus;
use App\Models\Author;
use Illuminate\Support\Str;

describe('update', function () {
    it('returns 401 when no token is provided', function () {
        $author = Author::factory()->create();

        $response = $this->putJson(route('authors.moderation.update', $author), ['status' => 'approved', 'revision' => 1]);

        $response->assertUnauthorized();
        expect($author->fresh()->isPending())->toBeTrue();
    });

    it('approves an author for an admin', function () {
        $this->travelTo('2026-01-01 10:00:00');
        $admin = actingAsAdmin();
        $author = Author::factory()->create();

        $response = $this->putJson(route('authors.moderation.update', $author), ['status' => 'approved', 'revision' => 1]);

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'approved')
            ->assertJsonPath('data.attributes.moderated_at', '2026-01-01T10:00:00.000000Z');
        expect($author->fresh())
            ->status->toBe(ModerationStatus::Approved)
            ->moderated_by->toBe($admin->id)
            ->moderated_at->toEqual(now());
    });

    it('rejects an author with a reason for an admin', function () {
        $admin = actingAsAdmin();
        $author = Author::factory()->create();

        $response = $this->putJson(route('authors.moderation.update', $author), [
            'status' => 'rejected',
            'revision' => 1,
            'rejection_reason' => 'This is not a real person.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'rejected')
            ->assertJsonPath('data.attributes.rejection_reason', 'This is not a real person.');
        expect($author->fresh())
            ->status->toBe(ModerationStatus::Rejected)
            ->moderated_by->toBe($admin->id)
            ->rejection_reason->toBe('This is not a real person.');
    });

    it('returns 403 when the user owns the author but is not an admin', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();

        $response = $this->putJson(route('authors.moderation.update', $author), ['status' => 'approved', 'revision' => 1]);

        $response->assertForbidden();
        expect($author->fresh()->isPending())->toBeTrue();
    });

    it('returns 404 when the author belongs to another user', function () {
        actingAsUser();
        $author = Author::factory()->create();

        $response = $this->putJson(route('authors.moderation.update', $author), ['status' => 'approved', 'revision' => 1]);

        $response->assertNotFound();
        expect($author->fresh()->isPending())->toBeTrue();
    });

    it('returns 404 when the author does not exist', function () {
        actingAsAdmin();

        $response = $this->putJson(route('authors.moderation.update', (string) Str::uuid7()), ['status' => 'approved', 'revision' => 1]);

        $response->assertNotFound();
    });

    it('returns 409 when the author was renamed after the reviewed revision', function (array $decision) {
        actingAsAdmin();
        $author = Author::factory()->create(['name' => 'Albert Einstien']);
        $author->update(['name' => 'Albert Einstein']);

        $response = $this->putJson(route('authors.moderation.update', $author), [...$decision, 'revision' => 1]);

        $response->assertConflict()
            ->assertJsonPath('errors.0.detail', 'This author has changed since revision 1. Review revision 2 before moderating it.');
        expect($author->fresh()->isPending())->toBeTrue();
    })->with([
        'approval' => [['status' => 'approved']],
        'rejection' => [['status' => 'rejected']],
    ]);

    it('returns 409 when the author is no longer pending', function () {
        actingAsAdmin();
        $author = Author::factory()->approved()->create();

        $response = $this->putJson(route('authors.moderation.update', $author), ['status' => 'rejected', 'revision' => 1]);

        $response->assertConflict()
            ->assertJsonPath('errors.0.detail', 'Only a pending author can be moderated, and this one is approved.');
        expect($author->fresh()->isApproved())->toBeTrue();
    });

    it('returns 422 when the status is not a decision', function () {
        actingAsAdmin();
        $author = Author::factory()->create();

        $response = $this->putJson(route('authors.moderation.update', $author), ['status' => 'pending']);

        $response->assertUnprocessable()->assertJsonApiValidationErrors(['status' => 'The selected status is invalid.']);
    });
});
