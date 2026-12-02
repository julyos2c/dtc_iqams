<?php

namespace App\Services;

use App\Jobs\SendPasswordResetLink;
use App\Models\User;

/**
 * Queues the private single-use password link (activation invitation or reset).
 * The job runs after the surrounding transaction commits; the token is created
 * only when the worker submits the email, so it never appears in a response.
 */
class AccountInvitationService
{
    public function queue(User $user, ?User $actor = null, string $purpose = 'invitation'): void
    {
        SendPasswordResetLink::dispatch($user->id, (int) $user->session_version)->afterCommit();

        app(AuditLogger::class)->record('account.invitation_queued', $user, [
            'purpose' => $purpose,
            'delivery' => 'password_reset_broker',
            'expires_in_minutes' => (int) config('auth.passwords.users.expire', 60),
        ], $actor);
    }
}
