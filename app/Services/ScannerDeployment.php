<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;

final class ScannerDeployment
{
    /** Read each time so withdrawing the file also stops long-lived processes. */
    public static function approval(int $terminal): ?array
    {
        if (!app()->environment('production')) {
            return null;
        }
        $path = config('scanner_deployment.approval_file');
        $key = config('scanner_deployment.public_key');
        $release = config('scanner_deployment.release');
        $origin = config('app.url');
        if (!$release || !$key || !$path || !is_file($path) || !str_starts_with($origin, 'https://')
            || request()->getSchemeAndHttpHost() !== $origin) {
            return null;
        }
        $envelope = json_decode((string) @file_get_contents($path, false, null, 0, 16385), true);
        $payload = $envelope['payload'] ?? null;
        $signature = $envelope['signature'] ?? null;
        if (!is_string($payload) || !is_string($signature) || !($signature = base64_decode($signature, true))
            || @openssl_verify($payload, $signature, $key, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }
        $grant = json_decode($payload, true);
        $now = now()->timestamp;
        if (!is_array($grant) || !Str::isUuid($grant['id'] ?? '') || ($grant['release'] ?? null) !== $release
            || ($grant['origin'] ?? null) !== $origin || !is_string($grant['approver'] ?? null) || !preg_match('/^[a-zA-Z0-9._-]{1,64}$/D', $grant['approver']) || ($grant['terminal'] ?? null) !== $terminal
            || !is_int($grant['starts'] ?? null) || !is_int($grant['capture_until'] ?? null) || !is_int($grant['recover_until'] ?? null)
            || $grant['starts'] > $now || $grant['starts'] >= $grant['capture_until']
            || $grant['capture_until'] > $grant['recover_until'] || $grant['recover_until'] <= $now) {
            return null;
        }
        return $grant;
    }

    public static function station(int $terminal): bool
    {
        return OperationalAttendance::enabled() || self::approval($terminal) !== null;
    }

    public static function capture(int $terminal): bool
    {
        if (OperationalAttendance::enabled()) {
            return true;
        }
        $grant = self::approval($terminal);
        return $grant && self::grantAcceptsCapture($grant);
    }

    public static function grantAcceptsCapture(array $grant): bool
    {
        return config('attendance.operational_sync') && now()->timestamp < $grant['capture_until']
            && !DB::table('scanner_capture_suspensions')->where('approval_id', $grant['id'])->exists();
    }

    public static function existingOperations(): bool
    {
        return OperationalAttendance::enabled() || (self::operationalMigration()->exists()
            && DB::table('scanner_offline_sessions')->whereNotNull('history_revision')->exists());
    }

    public static function operationalMigration(): Builder
    {
        return DB::table(config('database.migrations.table'))
            ->where('migration', '2026_11_24_000002_create_operational_attendance')->select('id')->limit(1);
    }
}
