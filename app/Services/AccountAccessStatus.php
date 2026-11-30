<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Account activation and link-delivery status for user management lists.
 *
 * Derived from existing state only: the account flags, the password broker's
 * token row (existence and age; the hashed token itself is never read out) and
 * the sanitized delivery audit trail. Two queries per page, regardless of size.
 */
final class AccountAccessStatus
{
    private const DELIVERY_LABELS = [
        'queued' => ['Queued for sending', 'slate'],
        'submitted_to_transport' => ['Accepted by mail server', 'emerald'],
        'attempt_failed' => ['Delivery attempt failed, retrying', 'amber'],
        'failed' => ['Delivery failed', 'red'],
        'throttled' => ['Not resent (previous link still valid)', 'amber'],
        'superseded' => ['Replaced by a newer request', 'slate'],
        'inactive_or_missing' => ['Not sent (account inactive)', 'red'],
    ];

    /**
     * @param  iterable<User|null>  $users
     * @return array<int, array{key:string,label:string,tone:string,delivery:?string,delivery_label:?string,delivery_tone:?string,delivery_at:?string,action:?string}>
     */
    public function forUsers(iterable $users): array
    {
        $users = collect($users)->filter()->keyBy('id');
        if ($users->isEmpty()) {
            return [];
        }

        $expireMinutes = (int) config('auth.passwords.users.expire', 60);
        $tokens = DB::table(config('auth.passwords.users.table', 'password_reset_tokens'))
            ->whereIn('email', $users->pluck('email')->filter()->all())
            ->pluck('created_at', 'email');

        $deliveries = $this->latestDeliveries($users->keys());

        return $users->mapWithKeys(function (User $user) use ($tokens, $deliveries, $expireMinutes) {
            $tokenCreated = $user->email && isset($tokens[$user->email]) ? Carbon::parse($tokens[$user->email]) : null;
            $tokenValid = $tokenCreated && $tokenCreated->gt(now()->subMinutes($expireMinutes));
            $delivery = $deliveries[$user->id] ?? null;

            [$key, $label, $tone] = match (true) {
                ! $user->isAccountActive() => ['disabled', 'Disabled', 'slate'],
                AccountProvisioning::awaitingFirstPassword($user) && $tokenValid => ['pending_activation', 'Pending Activation', 'amber'],
                AccountProvisioning::awaitingFirstPassword($user) && $tokenCreated !== null => ['invitation_expired', 'Invitation Expired', 'red'],
                AccountProvisioning::awaitingFirstPassword($user) && in_array($delivery['outcome'] ?? null, ['queued', 'attempt_failed'], true) => ['pending_activation', 'Pending Activation', 'amber'],
                AccountProvisioning::awaitingFirstPassword($user) => ['activation_not_sent', 'Pending Activation (no link sent)', 'red'],
                $tokenValid => ['reset_requested', 'Password Reset Requested', 'sky'],
                default => ['active', 'Active', 'emerald'],
            };

            [$deliveryLabel, $deliveryTone] = $delivery ? (self::DELIVERY_LABELS[$delivery['outcome']] ?? [ucfirst(str_replace('_', ' ', $delivery['outcome'])), 'slate']) : [null, null];

            return [$user->id => [
                'key' => $key,
                'label' => $label,
                'tone' => $tone,
                'delivery' => $delivery['outcome'] ?? null,
                'delivery_label' => $deliveryLabel,
                'delivery_tone' => $deliveryTone,
                'delivery_at' => $delivery['at'] ?? null,
                'action' => match ($key) {
                    'disabled' => null,
                    'pending_activation' => 'Resend Activation Email',
                    'invitation_expired', 'activation_not_sent' => 'Send Account Invitation',
                    default => 'Send Password Reset Link',
                },
            ]];
        })->all();
    }

    /** @return array<int, array{outcome:string, at:string}> */
    private function latestDeliveries(Collection $userIds): array
    {
        $rows = DB::table('audit_logs')
            ->whereIn('action', ['account.invitation_queued', 'account.password_link_delivery'])
            ->where('subject_type', User::class)
            ->whereIn('subject_id', $userIds->all())
            ->orderByDesc('id')
            ->get(['subject_id', 'action', 'metadata', 'created_at']);

        $latest = [];
        foreach ($rows as $row) {
            if (isset($latest[$row->subject_id])) {
                continue;
            }
            $metadata = is_array($row->metadata) ? $row->metadata : (json_decode((string) $row->metadata, true) ?: []);
            $latest[$row->subject_id] = [
                'outcome' => $row->action === 'account.invitation_queued' ? 'queued' : (string) ($metadata['outcome'] ?? 'unknown'),
                'at' => Carbon::parse($row->created_at)->diffForHumans(),
            ];
        }

        return $latest;
    }
}
