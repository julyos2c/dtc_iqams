<?php

namespace App\Services;

use App\Models\Student;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * The single write path for self-service profile changes, shared by the online
 * forms and offline synchronization. Only the supplied fields change.
 */
final class ProfileUpdateService
{
    /** @param array{name?:string,email?:string} $validated */
    public function applyUserProfile(User $user, array $validated): array
    {
        $user->fill(array_intersect_key($validated, array_flip(['name', 'email'])));
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        $changed = array_keys($user->getDirty());
        $user->save();

        return array_values(array_intersect($changed, ['name', 'email']));
    }

    /** @param array{email?:string,contact_number?:?string} $validated */
    public function applyStudentContact(User $user, Student $student, array $validated): array
    {
        $changed = [];
        if (array_key_exists('email', $validated)) {
            $changed = $this->applyUserProfile($user, ['email' => $validated['email']]);
        }
        if (array_key_exists('contact_number', $validated)) {
            $student->contact_number = $validated['contact_number'];
            if ($student->isDirty('contact_number')) {
                $changed[] = 'contact_number';
            }
            $student->save();
        }

        return $changed;
    }

    /** Stores an optimised avatar, points the account at it and removes the previous files. */
    public function replaceAvatar(User $user, UploadedFile $file): string
    {
        $images = app(ProfileImageService::class);
        $newPath = $images->store($file);
        $oldPath = $user->avatar_path;

        try {
            $user->forceFill(['avatar_path' => $newPath])->save();
        } catch (Throwable $exception) {
            $images->delete($newPath);
            throw $exception;
        }

        if ($oldPath && $oldPath !== $newPath) {
            $images->delete($oldPath);
        }

        return $newPath;
    }
}
