<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ProfileImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

class StudentProfileController extends Controller
{
    public function qr(Request $request, \App\Services\QrCredentialService $credentials): JsonResponse
    {
        $this->student($request);
        $credential = $request->user()->qrCredentials()->where('status', 'active')->first();

        if (! $credential) {
            return response()->json(['message' => 'No active QR code is assigned.'], 404)->header('Cache-Control', 'private, no-store');
        }

        return response()->json(['qr_code' => $credentials->plainText($credential)])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request): View
    {
        $student = $this->student($request);
        $student->load(['course.department', 'section']);

        return view('student.profile', compact('student'));
    }

    public function settings(Request $request): View
    {
        $student = $this->student($request);

        return view('student.settings', compact('student'));
    }

    public function updateContact(Request $request): RedirectResponse
    {
        $student = $this->student($request);
        $user = $request->user();
        // Partial update: only submitted fields change, so a request that omits a
        // field never erases its stored value.
        $validated = $request->validate(self::contactRules($user));
        abort_if($validated === [], 422, 'Submit at least one contact field.');

        app(\App\Services\ProfileUpdateService::class)->applyStudentContact($user, $student, $validated);
        app(AuditLogger::class)->record('account.profile_updated', $user, ['fields' => array_keys($validated)], $user, $request);

        return back()->with('success', 'Contact information updated successfully.');
    }

    public function updatePhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->student($request);
        $validated = $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $newPath = app(ProfileImageService::class)->store($validated['avatar']);
        $oldPath = $user->avatar_path;

        try {
            $user->update(['avatar_path' => $newPath]);
        } catch (Throwable $exception) {
            app(ProfileImageService::class)->delete($newPath);
            throw $exception;
        }

        if ($oldPath) {
            app(ProfileImageService::class)->delete($oldPath);
        }

        return back()->with('success', 'Profile photo updated successfully.');
    }

    public function removePhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->student($request);
        $oldPath = $user->avatar_path;
        $user->update(['avatar_path' => null]);

        if ($oldPath) {
            app(ProfileImageService::class)->delete($oldPath);
        }

        return back()->with('success', 'Profile photo removed.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $this->student($request);
        $validated = $request->validateWithBag('passwordUpdate', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => $validated['password'],
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        app(AuditLogger::class)->record(
            'account.password_changed',
            $user,
            ['source' => 'student_profile'],
            $user,
            $request,
        );
        app(\App\Services\PasswordChangeNotifier::class)->notify($user);
        $request->session()->regenerate();

        return back()->with('success', 'Password changed successfully.');
    }

    /** Shared by the online form and offline synchronization. */
    public static function contactRules(User $user): array
    {
        return [
            'email' => ['sometimes', 'required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'contact_number' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[0-9+() .-]*$/'],
        ];
    }

    private function student(Request $request)
    {
        return $request->user()->student
            ?? abort(403, 'No student profile linked to this account.');
    }
}
