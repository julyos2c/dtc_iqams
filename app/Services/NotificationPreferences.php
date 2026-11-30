<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NotificationPreferences
{
    public const LEAVE_RECEIPT = 'leave_submission_receipt';
    public const CANCEL_RECEIPT = 'leave_cancellation_receipt';
    public const WITHDRAWAL = 'leave_withdrawal_update';
    public const ENROLLMENT = 'enrollment_approval_update';

    private const OPTIONAL = [
        self::LEAVE_RECEIPT => ['Leave submission receipt', ['instructor', 'staff']],
        self::CANCEL_RECEIPT => ['Leave cancellation receipt', ['instructor', 'staff']],
        self::WITHDRAWAL => ['Withdrawn leave requests', ['admin']],
        self::ENROLLMENT => ['Approved student enrollments', ['instructor']],
    ];

    public static function optional(User $user): Collection
    {
        return collect(self::OPTIONAL)->filter(fn ($item) => $user->hasAnyRole($item[1]))
            ->map(fn ($item) => $item[0]);
    }

    public static function required(User $user): array
    {
        $bell = [];
        if ($user->isAdmin()) {
            $bell = ['Leave requests for review', 'Class cancellation requests for review'];
            if ($user->can('manage-scanner-security')) {
                $bell[] = 'Scanner security flags';
            }
        }
        if ($user->hasAnyRole(['instructor', 'staff'])) {
            $bell[] = 'Leave decisions';
        }
        if ($user->isInstructor()) {
            $bell[] = 'Class cancellation decisions';
            $bell[] = 'Student excuse requests for review';
        }
        if ($user->isStudent()) {
            $bell[] = 'Excuse request decisions';
        }
        $email = ['Password setup and reset links', 'Email verification'];
        if ($user->hasAnyRole(['instructor', 'staff', 'student'])) {
            $email[] = 'Temporary account credentials';
        }

        return array_filter([
            'In-app notifications' => $bell,
            'Attendance pages' => $user->hasAnyRole(['student', 'instructor']) ? ['Five-absence warning per subject'] : [],
            'Email' => $email,
        ]);
    }

    public static function enabled(User $user, string $key): bool
    {
        return ! self::optional($user)->has($key) || ! self::disabled($key)->where('user_id', $user->id)->exists();
    }

    public static function withdrawalRecipients(Builder $admins): Builder
    {
        return $admins->whereNotIn('users.id', self::disabled(self::WITHDRAWAL)->select('user_id'));
    }

    private static function disabled(string $key): \Illuminate\Database\Query\Builder
    {
        return DB::table('notification_preferences')->where('preference_key', $key)->where('enabled', false);
    }

    public static function settings(User $user): Collection
    {
        $options = self::optional($user);
        $disabled = DB::table('notification_preferences')->where('user_id', $user->id)
            ->whereIn('preference_key', $options->keys())->where('enabled', false)->pluck('preference_key');

        return $options->map(fn ($label, $key) => ['label' => $label, 'enabled' => ! $disabled->contains($key)]);
    }
}
