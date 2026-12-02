<?php

namespace App\Services;

use App\Models\NonTeachingStaff;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class StaffRegistration
{
    public static function rules(): array
    {
        return [
            'office_unit_id' => ['required', Rule::exists('office_units', 'id')->where('is_active', true)],
            'employee_no' => 'required|string|max:50|unique:non_teaching_staff,employee_no|unique:users,username',
            'name_prefix' => 'nullable|string|max:50',
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'name_suffix' => 'nullable|string|max:100',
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
        foreach (['name_prefix', 'middle_name', 'name_suffix'] as $field) {
            $validated[$field] = filled($validated[$field] ?? null) ? trim($validated[$field]) : null;
        }
        $employeeNo = $validated['employee_no'];
        $user = User::create([
            'username' => $employeeNo,
            'name' => NonTeachingStaff::formatFullName($validated),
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
        app(RoleAssignmentService::class)->assign($user, 'staff', $administrator);

        NonTeachingStaff::create([
            'user_id' => $user->id,
            'office_unit_id' => $validated['office_unit_id'],
            'employee_no' => $employeeNo,
            'name_prefix' => $validated['name_prefix'],
            'first_name' => $validated['first_name'],
            'middle_name' => $validated['middle_name'],
            'last_name' => $validated['last_name'],
            'name_suffix' => $validated['name_suffix'],
            'qr_code' => null,
        ]);
        app(QrCredentialService::class)->issue($user, $administrator);
        app(AccountInvitationService::class)->queue($user, $administrator);

        return $user;
    }
}
