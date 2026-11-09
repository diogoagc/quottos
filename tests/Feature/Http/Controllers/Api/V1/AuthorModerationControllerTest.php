<?php

use App\Enums\ModerationStatus;
use App\Models\Author;
use Illuminate\Support\Str;

describe('update', function () {
    it('returns 401 when no token is provided', function () {
        $author = Author::factory()->create();

        $response = $this->putJson(route('authors.moderation.update', $author), ['status' => 'approved']);

        $response->assertUnauthorized();
        expect($author->fresh()->isPending())->toBeTrue();
    });

    it('approves an author for an admin', function () {
        $this->travelTo('2026-01-01 10:00:00');
        $admin = actingAsAdmin();
        $author = Author::factory()->create();

        $response = $this->putJson(route('authors.moderation.update', $author), ['status' => 'approved']);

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

        $response = $this->putJson(route('authors.moderation.update', $author), ['status' => 'approved']);

        $response->assertForbidden();
        expect($author->fresh()->isPending())->toBeTrue();
    });

    it('returns 404 when the author belongs to another user', function () {
        actingAsUser();
        $author = Author::factory()->create();

        $response = $this->putJson(route('authors.moderation.update', $author), ['status' => 'approved']);

        $response->assertNotFound();
        expect($author->fresh()->isPending())->toBeTrue();
    });

    it('returns 404 when the author does not exist', function () {
        actingAsAdmin();

        $response = $this->putJson(route('authors.moderation.update', (string) Str::uuid7()), ['status' => 'approved']);

        $response->assertNotFound();
    });

    it('returns 422 when the status is not a decision', function () {
        actingAsAdmin();
        $author = Author::factory()->create();

        $response = $this->putJson(route('authors.moderation.update', $author), ['status' => 'pending']);

        $response->assertUnprocessable()->assertJsonApiValidationErrors(['status' => 'The selected status is invalid.']);
    });
});
