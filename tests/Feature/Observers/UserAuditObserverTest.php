<?php

use App\Models\AuditLog;
use App\Models\Quote;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('audits an account deleted by its user once, and not each piece of its content', function () {
    $user = Sanctum::actingAs(User::factory()->create(['password' => 'secret']));
    Quote::factory()->for($user, 'creator')->create();

    $this->deleteJson(route('auth.me.destroy'), ['password' => 'secret'])->assertNoContent();

    $entry = AuditLog::query()->where('event', 'user.deleted')->sole();
    expect($entry)
        ->actor_id->toBe($user->id)
        ->subject_id->toBe($user->id)
        ->properties->toBeNull();
    expect(AuditLog::query()->where('event', 'quote.deleted')->exists())->toBeFalse();
});

it('audits an account deleted by an admin, credited to the admin', function () {
    $user = User::factory()->create();
    $admin = actingAsAdmin();

    $this->deleteJson(route('users.destroy', $user))->assertNoContent();

    expect(AuditLog::query()->where('event', 'user.deleted')->sole())
        ->actor_id->toBe($admin->id)
        ->subject_id->toBe($user->id);
});

it('audits a promotion and a demotion, credited to the admin', function () {
    $user = User::factory()->create();
    $admin = actingAsAdmin();

    $this->patchJson(route('users.update', $user), ['is_admin' => true])->assertOk();
    $this->patchJson(route('users.update', $user), ['is_admin' => false])->assertOk();

    expect(AuditLog::query()->where('subject_id', $user->id)->oldest()->get()->map->only('event', 'actor_id')->all())->toBe([
        ['event' => 'user.promoted', 'actor_id' => $admin->id],
        ['event' => 'user.demoted', 'actor_id' => $admin->id],
    ]);
});

it('audits a promotion from the command line, with nobody to credit', function () {
    $user = User::factory()->create(['email' => 'jane@example.com']);

    $this->artisan('app:make-admin', ['email' => 'jane@example.com'])->assertSuccessful();

    expect(AuditLog::query()->where('event', 'user.promoted')->sole())
        ->actor_id->toBeNull()
        ->subject_id->toBe($user->id);
});

it('records nothing when a change keeps the admin flag', function () {
    $user = User::factory()->create();
    actingAsAdmin();

    $this->patchJson(route('users.update', $user), ['name' => 'Ada Lovelace', 'is_admin' => false])->assertOk();

    expect(AuditLog::query()->where('subject_id', $user->id)->exists())->toBeFalse();
});
