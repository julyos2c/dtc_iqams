<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Sends the "password changed" security notice after a holder-initiated change. */
final class PasswordChangeNotifier
{
    public function notify(User $user): void
    {
        if (! $user->email) {
            return;
        }

        try {
            $user->notify(new PasswordChangedNotification(now()->timezone(config('app.timezone'))->format('F j, Y g:i A T')));
        } catch (Throwable $exception) {
            // The password change has already succeeded; delivery problems must not undo it.
            Log::warning('Password changed notice could not be queued.', ['user_id' => $user->id, 'exception' => $exception::class]);
        }
    }
}
