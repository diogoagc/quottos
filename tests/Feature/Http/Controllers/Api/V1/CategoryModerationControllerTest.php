<?php

use App\Enums\ModerationStatus;
use App\Models\Category;
use Illuminate\Support\Str;

describe('update', function () {
    it('returns 401 when no token is provided', function () {
        $category = Category::factory()->create();

        $response = $this->putJson(route('categories.moderation.update', $category), ['status' => 'approved']);

        $response->assertUnauthorized();
        expect($category->fresh()->isPending())->toBeTrue();
    });

    it('approves a category for an admin', function () {
        $this->travelTo('2026-01-01 10:00:00');
        $admin = actingAsAdmin();
        $category = Category::factory()->create();

        $response = $this->putJson(route('categories.moderation.update', $category), ['status' => 'approved']);

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'approved')
            ->assertJsonPath('data.attributes.moderated_at', '2026-01-01T10:00:00.000000Z');
        expect($category->fresh())
            ->status->toBe(ModerationStatus::Approved)
            ->moderated_by->toBe($admin->id)
            ->moderated_at->toEqual(now());
    });

    it('rejects a category with a reason for an admin', function () {
        $admin = actingAsAdmin();
        $category = Category::factory()->create();

        $response = $this->putJson(route('categories.moderation.update', $category), [
            'status' => 'rejected',
            'rejection_reason' => 'Too vague.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'rejected')
            ->assertJsonPath('data.attributes.rejection_reason', 'Too vague.');
        expect($category->fresh())
            ->status->toBe(ModerationStatus::Rejected)
            ->moderated_by->toBe($admin->id)
            ->rejection_reason->toBe('Too vague.');
    });

    it('returns 403 when the user owns the category but is not an admin', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create();

        $response = $this->putJson(route('categories.moderation.update', $category), ['status' => 'approved']);

        $response->assertForbidden();
        expect($category->fresh()->isPending())->toBeTrue();
    });

    it('returns 404 when the category belongs to another user', function () {
        actingAsUser();
        $category = Category::factory()->create();

        $response = $this->putJson(route('categories.moderation.update', $category), ['status' => 'approved']);

        $response->assertNotFound();
        expect($category->fresh()->isPending())->toBeTrue();
    });

    it('returns 404 when the category does not exist', function () {
        actingAsAdmin();

        $response = $this->putJson(route('categories.moderation.update', (string) Str::uuid7()), ['status' => 'approved']);

        $response->assertNotFound();
    });

    it('returns 422 when the status is not a decision', function () {
        actingAsAdmin();
        $category = Category::factory()->create();

        $response = $this->putJson(route('categories.moderation.update', $category), ['status' => 'pending']);

        $response->assertUnprocessable()->assertJsonApiValidationErrors(['status' => 'The selected status is invalid.']);
    });
});
