<?php

namespace App\Services;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * New and reset accounts never receive a password that any person knows.
 *
 * The stored hash belongs to a long random secret that is discarded immediately.
 * The account holder chooses the only usable password through the private
 * single-use email link issued by {@see AccountInvitationService}.
 */
final class AccountProvisioning
{
    public static function undisclosedPasswordHash(): string
    {
        return Hash::make(Str::password(64));
    }

    /** True while the account holder has never chosen their own password. */
    public static function awaitingFirstPassword(\App\Models\User $user): bool
    {
        return (bool) $user->must_change_password && $user->password_changed_at === null;
    }
}
