<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountInvitationService;
use App\Services\AccountProvisioning;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Administrator-initiated account access help.
 *
 * The administrator never sees, chooses or retrieves a password and never sees
 * the link token. The action queues a private single-use link to the holder's
 * registered email address:
 *  - accounts that never chose a password receive the activation invitation,
 *    and any legacy guessable temporary password is replaced by an undisclosed one;
 *  - active accounts receive a reset link; their current password keeps working
 *    until the holder completes the reset.
 */
class UserAccountPasswordController extends Controller
{
    private const MAX_LINKS_PER_WINDOW = 3;

    private const WINDOW_SECONDS = 900;

    public function reset(Request $request, User $user): RedirectResponse
    {
        abort_if($request->user()->is($user), 422, 'Use your own profile or the sign-in page to change your password.');

        $limiterKey = 'admin-password-link:'.$user->id;
        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_LINKS_PER_WINDOW)) {
            $minutes = (int) ceil(RateLimiter::availableIn($limiterKey) / 60);

            return back()->with('error', "Too many links were requested for this account. Try again in {$minutes} minute(s).");
        }

        $purpose = DB::transaction(function () use ($user, $request): string {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $role = $lockedUser->primaryRoleName();
            abort_unless(in_array($role, ['student', 'instructor', 'staff'], true), 422, 'This account does not support administrative password help.');
            abort_unless($lockedUser->isAccountActive(), 422, 'Activate the account before sending a password link.');
            abort_unless(filled($lockedUser->email), 422, 'Add an email address to this account before sending a password link.');

            $purpose = AccountProvisioning::awaitingFirstPassword($lockedUser) ? 'invitation' : 'reset';
            if ($purpose === 'invitation') {
                // Close any legacy guessable temporary password and end its sessions.
                $lockedUser->forceFill([
                    'password' => AccountProvisioning::undisclosedPasswordHash(),
                    'must_change_password' => true,
                    'password_changed_at' => null,
                    'remember_token' => Str::random(60),
                    'session_version' => (int) $lockedUser->session_version + 1,
                ])->save();
                // Earlier links stop working; the queued job issues a fresh one.
                Password::broker()->deleteToken($lockedUser);
            }

            app(AuditLogger::class)->record('account.password_link_requested', $lockedUser, [
                'role' => $role,
                'purpose' => $purpose,
                'source' => 'admin',
            ], $request->user(), $request);
            app(AccountInvitationService::class)->queue($lockedUser, $request->user(), $purpose);

            return $purpose;
        });

        RateLimiter::hit($limiterKey, self::WINDOW_SECONDS);

        $label = $purpose === 'invitation' ? 'An account activation link' : 'A password reset link';

        return back()->with('success', "{$label} has been queued for delivery to {$user->email}. You will not see the link or the password; only the account holder can choose it.");
    }
}
