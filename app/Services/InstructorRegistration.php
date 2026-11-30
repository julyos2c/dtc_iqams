<?php

namespace App\Services;

use App\Models\Instructor;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class InstructorRegistration
{
    public static function rules(): array
    {
        return [
            'department_id' => ['required', Rule::exists('departments', 'id')->whereNull('archived_at')],
            'employee_no' => 'required|string|max:50|unique:instructors,employee_no|unique:users,username',
            'name_prefix' => 'nullable|string|max:50',
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'professional_credentials' => 'nullable|string|max:255',
            'email' => 'required|email|unique:users,email',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ];
    }

    /**
     * Called inside the account creation transaction. The username is the
     * employee number. The password is undisclosed: the holder chooses it
     * through the invitation link queued here (dispatched after commit).
     */
    public function create(array $validated, User $administrator, ?string $avatarPath = null): User
    {
        $employeeNo = $validated['employee_no'];
        $user = User::create([
            'username' => $employeeNo,
            'name' => Instructor::formatFullName($validated),
            'email' => $validated['email'],
            'avatar_path' => $avatarPath,
            'password' => AccountProvisioning::undisclosedPasswordHash(),
            'status' => 'active',
        ]);

        $user->forceFill([
            'must_change_password' => true,
            'password_changed_at' => null,
            'email_verified_at' => null,
        ])->saveQuietly();
        app(RoleAssignmentService::class)->assign($user, 'instructor', $administrator);

        Instructor::create([
            'user_id' => $user->id,
            'department_id' => $validated['department_id'],
            'employee_no' => $employeeNo,
            'name_prefix' => $validated['name_prefix'] ?? null,
            'first_name' => $validated['first_name'],
            'middle_name' => $validated['middle_name'] ?? null,
            'last_name' => $validated['last_name'],
            'professional_credentials' => $validated['professional_credentials'] ?? null,
            'qr_code' => null,
        ]);
        app(QrCredentialService::class)->issue($user, $administrator);
        app(AccountInvitationService::class)->queue($user, $administrator);

        return $user;
    }
}