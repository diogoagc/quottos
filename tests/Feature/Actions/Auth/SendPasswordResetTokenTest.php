<?php

use App\Actions\Auth\SendPasswordResetToken;
use App\Models\User;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Symfony\Component\Mailer\Exception\TransportException;

/**
 * Only an email with an account sends anything, so a thrown mail failure would answer 500 for those emails alone.
 */
it('reports a reset email that cannot be sent instead of throwing', function () {
    Exceptions::fake();
    Event::listen(NotificationSending::class, fn () => throw new TransportException('The mail server is down.'));
    User::factory()->create(['email' => 'jane@example.com']);

    app(SendPasswordResetToken::class)->handle('jane@example.com');

    Exceptions::assertReported(TransportException::class);
});
