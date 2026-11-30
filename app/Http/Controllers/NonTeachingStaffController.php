<?php

namespace App\Http\Controllers;

use App\Models\NonTeachingStaff;
use App\Models\OfficeUnit;
use App\Models\User;
use App\Services\StaffRegistration;
use App\Services\AdminAccountProtectionService;
use App\Services\AuditLogger;
use App\Services\QrCredentialService;
use App\Services\RoleAssignmentService;
use App\Services\ProfileImageService;
use App\Support\UserManagementSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class NonTeachingStaffController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $query = NonTeachingStaff::query();
        UserManagementSearch::apply($query, $search, 'employee_no');

        $staffMembers = (clone $query)
            ->select(['id', 'user_id', 'office_unit_id', 'employee_no', 'name_prefix', 'first_name', 'middle_name', 'last_name', 'name_suffix', 'created_at'])
            ->with([
                'user:id,username,name,email,avatar_path,status,must_change_password,password_changed_at',
                'officeUnit:id,code,name',
            ])
            ->latest('non_teaching_staff.created_at')->paginate(10)->withQueryString();

        $officeUnits = OfficeUnit::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']);

        $staffUserIds = (clone $query)->pluck('user_id')->values();
        $accountAccess = app(\App\Services\AccountAccessStatus::class)->forUsers($staffMembers->getCollection()->pluck('user'));

        return view('non-teaching-staff.index', compact('staffMembers', 'officeUnits', 'staffUserIds', 'accountAccess'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate(StaffRegistration::rules());

        $validated = $this->normalizeOptionalNameParts($validated);

        $avatarPath = $request->hasFile('avatar')
            ? app(ProfileImageService::class)->store($request->file('avatar'))
            : null;

        $administrator = $request->user();

        try {
            $user = DB::transaction(function () use ($validated, $administrator, $avatarPath, $request) {
                $user = app(StaffRegistration::class)->create($validated, $administrator, $avatarPath);
                app(AuditLogger::class)->record('account.created', $user, ['role' => 'staff'], $administrator, $request);

                return $user;
            });
        } catch (\Throwable $exception) {
            app(ProfileImageService::class)->delete($avatarPath);
            throw $exception;
        }

        return redirect()->route('non-teaching-staff.index')
            ->with('success', "Account {$user->username} created. An activation email with a private password setup link has been queued for {$user->email}. Check the account's email status for delivery.")
            ->with('keep_create_modal_open', true);

    }

    /**
     * Display the specified resource.
     */
    public function show(NonTeachingStaff $nonTeachingStaff)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(NonTeachingStaff $nonTeachingStaff)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, NonTeachingStaff $nonTeachingStaff)
    {
        $validated = $request->validate([
            'office_unit_id' => ['required', Rule::exists('office_units', 'id')->where('is_active', true)],
            'name_prefix' => 'nullable|string|max:50',
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'name_suffix' => 'nullable|string|max:100',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        $validated = $this->normalizeOptionalNameParts($validated);

        $oldAvatarPath = $nonTeachingStaff->user->avatar_path;
        $newAvatarPath = $request->hasFile('avatar')
            ? app(ProfileImageService::class)->store($request->file('avatar'))
            : null;

        try {
            DB::transaction(function () use ($validated, $nonTeachingStaff, $newAvatarPath) {
                $nonTeachingStaff->update($validated);
                $nonTeachingStaff->user->update(array_filter([
                    'name' => $nonTeachingStaff->fullName(),
                    'avatar_path' => $newAvatarPath,
                ], fn ($value) => $value !== null));
            });
        } catch (\Throwable $exception) {
            if ($newAvatarPath) {
                app(ProfileImageService::class)->delete($newAvatarPath);
            }
            throw $exception;
        }

        if ($newAvatarPath && $oldAvatarPath) {
            app(ProfileImageService::class)->delete($oldAvatarPath);
        }

        app(AuditLogger::class)->record('account.profile_updated', $nonTeachingStaff->user, [
            'profile' => 'staff',
            'profile_id' => $nonTeachingStaff->id,
        ], $request->user(), $request);

        return redirect()->route('non-teaching-staff.index')->with('success', 'Staff member updated successfully.');
    }

    private function normalizeOptionalNameParts(array $validated): array
    {
        foreach (['name_prefix', 'middle_name', 'name_suffix'] as $field) {
            $value = trim((string) ($validated[$field] ?? ''));
            $validated[$field] = $value === '' ? null : $value;
        }

        return $validated;
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, NonTeachingStaff $nonTeachingStaff)
    {
        $user = $nonTeachingStaff->user;

        DB::transaction(function () use ($nonTeachingStaff, $user, $request) {
            $lockedUser = app(AdminAccountProtectionService::class)->assertCanChangeStatus($user, 'inactive');
            $oldStatus = $lockedUser->status;
            $lockedUser->update(['status' => 'inactive']);
            app(AuditLogger::class)->record('account.status_changed', $lockedUser, [
                'from' => $oldStatus,
                'to' => 'inactive',
                'record' => 'staff_account',
                'profile_id' => $nonTeachingStaff->id,
            ], $request->user(), $request);
        });

        return redirect()->route('non-teaching-staff.index')->with('success', 'Staff account deactivated successfully.');
    }
}
