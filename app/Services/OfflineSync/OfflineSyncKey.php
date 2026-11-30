<?php

namespace App\Services\OfflineSync;

use App\Models\User;
use RuntimeException;

/**
 * Per-user AES-256-GCM key for data a browser keeps while offline.
 *
 * Derived from the application key, so it is never stored server-side. The
 * browser imports it as a non-extractable key, so another account using the
 * same browser cannot decrypt this user's pending records, and a forged
 * cross-site request cannot produce a payload the server will accept.
 */
final class OfflineSyncKey
{
    private const CONTEXT = 'iqams-offline-sync:v1:';

    public static function forUser(User $user): string
    {
        $appKey = (string) config('app.key');
        if (str_starts_with($appKey, 'base64:')) {
            $appKey = base64_decode(substr($appKey, 7), true) ?: '';
        }
        if ($appKey === '') {
            throw new RuntimeException('Application key is not configured.');
        }

        return hash_hmac('sha256', self::CONTEXT.$user->getKey(), $appKey, true);
    }

    /** @return array<mixed>|null Null when the payload was not produced with this user's key. */
    public static function decrypt(User $user, string $ivBase64, string $dataBase64): ?array
    {
        $iv = base64_decode($ivBase64, true);
        $data = base64_decode($dataBase64, true);
        if ($iv === false || strlen($iv) !== 12 || $data === false || strlen($data) < 17) {
            return null;
        }

        // WebCrypto appends the 16-byte authentication tag to the ciphertext.
        $plain = openssl_decrypt(substr($data, 0, -16), 'aes-256-gcm', self::forUser($user), OPENSSL_RAW_DATA, $iv, substr($data, -16));
        if ($plain === false) {
            return null;
        }

        $decoded = json_decode($plain, true);

        return is_array($decoded) ? $decoded : null;
    }
}
