<?php

namespace App\Services\OfflineSync;

use App\Http\Controllers\StudentProfileController;
use App\Models\OfflineSyncTransaction;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ProfileUpdateService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Applies offline transactions exactly once.
 *
 * Idempotency: the client UUID is unique in offline_sync_transactions and the
 * transaction row is written in the same database transaction as the change,
 * under a lock on the owner's user row. A repeated UUID returns the stored
 * result without touching data.
 *
 * Conflicts: each transaction carries the server values the user started from
 * ("original"). A field is applied only when the server still holds that value.
 * Otherwise both values are kept on the transaction and the server value wins
 * until the owner chooses. Other fields in the same transaction still apply.
 */
final class OfflineSyncProcessor
{
    public const TYPES = ['profile.update', 'student.contact', 'profile.avatar'];

    public const MAX_AVATAR_BYTES = 2 * 1024 * 1024;

    private const HELD_DISK = 'local';

    private const HELD_DIR = 'offline-sync-held';

    /** @return array{0:int,1:array} HTTP status and response body */
    public function process(User $user, array $envelope): array
    {
        $existing = OfflineSyncTransaction::where('uuid', $envelope['uuid'])->first();
        if ($existing) {
            return $this->replay($user, $existing);
        }

        $payload = OfflineSyncKey::decrypt($user, $envelope['iv'], $envelope['data']);
        if ($payload === null) {
            // Not encrypted with this account's key: another account's record or a forged request.
            return [409, ['status' => 'wrong_user', 'message' => 'This change was saved by a different account and cannot be applied to yours.']];
        }

        try {
            $record = DB::transaction(function () use ($user, $envelope, $payload) {
                $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
                $record = OfflineSyncTransaction::create([
                    'uuid' => $envelope['uuid'],
                    'user_id' => $lockedUser->id,
                    'type' => $envelope['type'],
                    'status' => 'processing',
                    'client_created_at' => $envelope['created_at'] ?? null,
                ]);

                $outcome = match ($envelope['type']) {
                    'profile.update' => $this->applyFields($lockedUser, $payload, $record, 'profile'),
                    'student.contact' => $this->applyFields($lockedUser, $payload, $record, 'student'),
                    'profile.avatar' => $this->applyAvatar($lockedUser, $payload, $record),
                };

                $record->fill($outcome)->save();

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent submission of the same UUID committed first.
            return $this->replay($user, OfflineSyncTransaction::where('uuid', $envelope['uuid'])->firstOrFail());
        }

        app(AuditLogger::class)->record('offline_sync.'.$record->status, $user, [
            'transaction' => $record->uuid,
            'type' => $record->type,
            'applied_fields' => $record->applied_fields ?? [],
            'conflict_fields' => collect($record->conflicts ?? [])->pluck('field')->all(),
        ], $user);

        return [$record->status === OfflineSyncTransaction::REJECTED ? 422 : 200, $record->result()];
    }

    /** The owner's decision on a conflicted transaction. */
    public function resolve(User $user, OfflineSyncTransaction $record, string $choice): array
    {
        abort_unless($record->user_id === $user->id, 404);
        abort_unless($record->status === OfflineSyncTransaction::CONFLICT, 422, 'This change has no open conflict.');

        $record = DB::transaction(function () use ($user, $record, $choice) {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $record = OfflineSyncTransaction::whereKey($record->id)->lockForUpdate()->firstOrFail();
            abort_unless($record->status === OfflineSyncTransaction::CONFLICT, 422, 'This change has no open conflict.');

            $applied = $record->applied_fields ?? [];
            if ($choice === 'client') {
                if ($record->type === 'profile.avatar') {
                    $applied = array_merge($applied, $this->applyHeldAvatar($lockedUser, $record));
                } else {
                    $values = collect($record->conflicts)->mapWithKeys(fn ($conflict) => [$conflict['field'] => $conflict['client']])->all();
                    $validated = $this->validateFields($lockedUser, $record->type === 'student.contact' ? 'student' : 'profile', $values);
                    $applied = array_merge($applied, $this->write($lockedUser, $record->type === 'student.contact' ? 'student' : 'profile', $validated));
                }
            }
            if ($record->held_file) {
                Storage::disk(self::HELD_DISK)->delete($record->held_file);
            }

            $record->fill([
                'status' => OfflineSyncTransaction::RESOLVED,
                'resolution' => $choice === 'client' ? 'kept_device_version' : 'kept_server_version',
                'resolved_at' => now(),
                'applied_fields' => array_values(array_unique($applied)),
                'held_file' => null,
            ])->save();

            return $record;
        });

        app(AuditLogger::class)->record('offline_sync.resolved', $user, [
            'transaction' => $record->uuid,
            'type' => $record->type,
            'resolution' => $record->resolution,
        ], $user);

        return $record->result();
    }

    private function replay(User $user, OfflineSyncTransaction $existing): array
    {
        if ($existing->user_id !== $user->id) {
            return [409, ['status' => 'wrong_user', 'message' => 'This change belongs to a different account.']];
        }

        return [$existing->status === OfflineSyncTransaction::REJECTED ? 422 : 200, $existing->result(duplicate: true)];
    }

    private function applyFields(User $user, array $payload, OfflineSyncTransaction $record, string $scope): array
    {
        $allowed = $scope === 'student' ? ['email', 'contact_number'] : ['name', 'email'];
        if ($scope === 'student' && ! $user->student) {
            return $this->rejected(['type' => ['Only student accounts can update student contact details.']]);
        }
        if ($scope === 'profile' && $user->isStudent()) {
            return $this->rejected(['type' => ['Students update their contact details from the student profile.']]);
        }

        $fields = array_intersect_key((array) ($payload['fields'] ?? []), array_flip($allowed));
        $original = (array) ($payload['original'] ?? []);
        if ($fields === []) {
            return $this->rejected(['fields' => ['No supported profile field was included.']]);
        }

        $current = $this->currentValues($user, $scope);
        $toApply = [];
        $conflicts = [];
        foreach ($fields as $field => $client) {
            $client = is_string($client) ? trim($client) : $client;
            if ($field === 'email' && is_string($client)) {
                $client = Str::lower($client);
            }
            $server = $current[$field] ?? null;
            if ($this->same($server, $client)) {
                continue; // Already the desired value.
            }
            if (array_key_exists($field, $original) && ! $this->same($server, $original[$field])) {
                $conflicts[] = ['field' => $field, 'server' => $server, 'client' => $client, 'original' => $original[$field]];

                continue;
            }
            $toApply[$field] = $client;
        }

        $validator = Validator::make($toApply, $this->fieldRules($user, $scope));
        if ($validator->fails()) {
            return $this->rejected($validator->errors()->toArray());
        }

        $applied = $toApply === [] ? [] : $this->write($user, $scope, $validator->validated());

        return [
            'status' => $conflicts ? OfflineSyncTransaction::CONFLICT : OfflineSyncTransaction::APPLIED,
            'applied_fields' => $applied,
            'conflicts' => $conflicts ?: null,
        ];
    }

    private function applyAvatar(User $user, array $payload, OfflineSyncTransaction $record): array
    {
        $bytes = base64_decode((string) ($payload['file'] ?? ''), true);
        if ($bytes === false || $bytes === '') {
            return $this->rejected(['avatar' => ['The photo saved on this device could not be read.']]);
        }
        if (strlen($bytes) > self::MAX_AVATAR_BYTES) {
            return $this->rejected(['avatar' => ['The photo must not be larger than 2 MB.']]);
        }

        $extension = match ((new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };
        if ($extension === null) {
            return $this->rejected(['avatar' => ['The photo must be a JPG, PNG or WebP image.']]);
        }

        $originalPath = $payload['original_avatar_path'] ?? null;
        if (($user->avatar_path ?? null) !== $originalPath) {
            // The photo changed on the server since this device went offline: keep both.
            $held = self::HELD_DIR.'/'.$record->uuid.'.'.$extension;
            Storage::disk(self::HELD_DISK)->put($held, $bytes);

            return [
                'status' => OfflineSyncTransaction::CONFLICT,
                'applied_fields' => [],
                'held_file' => $held,
                'conflicts' => [[
                    'field' => 'avatar',
                    'server' => $user->avatar_url,
                    'client' => 'Photo chosen on this device',
                    'original' => null,
                ]],
            ];
        }

        $file = $this->uploadedFile($bytes, $extension, (string) ($payload['name'] ?? 'photo.'.$extension));
        try {
            $validator = Validator::make(['avatar' => $file], ['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
            if ($validator->fails()) {
                return $this->rejected($validator->errors()->toArray());
            }
            app(ProfileUpdateService::class)->replaceAvatar($user, $file);
        } finally {
            @unlink($file->getPathname());
        }

        return ['status' => OfflineSyncTransaction::APPLIED, 'applied_fields' => ['avatar']];
    }

    private function applyHeldAvatar(User $user, OfflineSyncTransaction $record): array
    {
        $disk = Storage::disk(self::HELD_DISK);
        abort_unless($record->held_file && $disk->exists($record->held_file), 422, 'The photo kept for this conflict is no longer available.');

        $extension = pathinfo($record->held_file, PATHINFO_EXTENSION);
        $file = $this->uploadedFile($disk->get($record->held_file), $extension, 'photo.'.$extension);
        try {
            app(ProfileUpdateService::class)->replaceAvatar($user, $file);
        } finally {
            @unlink($file->getPathname());
        }

        return ['avatar'];
    }

    private function uploadedFile(string $bytes, string $extension, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'iqams-offline-');
        file_put_contents($path, $bytes);
        $name = Str::limit(preg_replace('/[^A-Za-z0-9._-]/', '_', basename($name)) ?: 'photo', 100, '');

        return new UploadedFile($path, pathinfo($name, PATHINFO_FILENAME).'.'.$extension, null, null, true);
    }

    private function validateFields(User $user, string $scope, array $values): array
    {
        return Validator::make($values, $this->fieldRules($user, $scope))->validate();
    }

    private function fieldRules(User $user, string $scope): array
    {
        return $scope === 'student'
            ? StudentProfileController::contactRules($user)
            : [
                'name' => ['sometimes', 'required', 'string', 'max:255'],
                'email' => ['sometimes', 'required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            ];
    }

    private function write(User $user, string $scope, array $validated): array
    {
        $service = app(ProfileUpdateService::class);

        return $scope === 'student'
            ? $service->applyStudentContact($user, $user->student, $validated)
            : $service->applyUserProfile($user, $validated);
    }

    private function currentValues(User $user, string $scope): array
    {
        return $scope === 'student'
            ? ['email' => $user->email, 'contact_number' => $user->student?->contact_number]
            : ['name' => $user->name, 'email' => $user->email];
    }

    private function same(mixed $a, mixed $b): bool
    {
        $normalize = fn ($value) => $value === null ? '' : trim((string) $value);

        return $normalize($a) === $normalize($b);
    }

    private function rejected(array $errors): array
    {
        return ['status' => OfflineSyncTransaction::REJECTED, 'applied_fields' => [], 'errors' => $errors];
    }
}
