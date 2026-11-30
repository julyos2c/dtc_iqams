<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Instructor;
use App\Models\User;
use App\Services\InstructorRegistration;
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

class InstructorController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $query = Instructor::query();
        UserManagementSearch::apply($query, $search, 'employee_no');

        $instructors = (clone $query)
            ->select(['id', 'user_id', 'department_id', 'employee_no', 'name_prefix', 'first_name', 'middle_name', 'last_name', 'professional_credentials', 'created_at'])
            ->with([
                'user:id,username,name,email,avatar_path,status,must_change_password,password_changed_at',
                'department:id,department_code,department_name',
            ])
            ->latest('instructors.created_at')->paginate(10)->withQueryString();

        $departments = Department::active()->orderBy('department_name')->get(['id', 'department_code', 'department_name']);

        $instructorUserIds = (clone $query)->pluck('user_id')->values();
        $accountAccess = app(\App\Services\AccountAccessStatus::class)->forUsers($instructors->getCollection()->pluck('user'));

        return view('instructors.index', compact('instructors', 'departments', 'instructorUserIds', 'accountAccess'));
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
        $validated = $request->validate(InstructorRegistration::rules());

        $avatarPath = $request->hasFile('avatar')
            ? app(ProfileImageService::class)->store($request->file('avatar'))
            : null;

        $administrator = $request->user();

        try {
            $user = DB::transaction(function () use ($validated, $administrator, $avatarPath, $request) {
                $user = app(InstructorRegistration::class)->create($validated, $administrator, $avatarPath);
                app(AuditLogger::class)->record('account.created', $user, ['role' => 'instructor'], $administrator, $request);

                return $user;
            });
        } catch (\Throwable $exception) {
            app(ProfileImageService::class)->delete($avatarPath);
            throw $exception;
        }

        return redirect()->route('instructors.index')
            ->with('success', "Account {$user->username} created. An activation email with a private password setup link has been queued for {$user->email}. Check the account's email status for delivery.")
            ->with('keep_create_modal_open', true);

    }

    /**
     * Display the specified resource.
     */
    public function show(Instructor $instructor)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Instructor $instructor)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Instructor $instructor)
    {
        $validated = $request->validate([
            'department_id' => ['required', Rule::exists('departments', 'id')->whereNull('archived_at')],
            'name_prefix' => 'nullable|string|max:50',
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'professional_credentials' => 'nullable|string|max:255',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        $oldAvatarPath = $instructor->user->avatar_path;
        $newAvatarPath = $request->hasFile('avatar')
            ? app(ProfileImageService::class)->store($request->file('avatar'))
            : null;

        try {
            DB::transaction(function () use ($validated, $instructor, $newAvatarPath) {
                $instructor->update($validated);
                $instructor->user->update(array_filter([
                    'name' => Instructor::formatFullName($validated),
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

        app(AuditLogger::class)->record('account.profile_updated', $instructor->user, [
            'profile' => 'instructor',
            'profile_id' => $instructor->id,
        ], $request->user(), $request);

        return redirect()->route('instructors.index')->with('success', 'Instructor updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Instructor $instructor)
    {
        $user = $instructor->user;

        DB::transaction(function () use ($instructor, $user, $request) {
            $lockedUser = app(AdminAccountProtectionService::class)->assertCanChangeStatus($user, 'inactive');
            $oldStatus = $lockedUser->status;
            $lockedUser->update(['status' => 'inactive']);
            app(AuditLogger::class)->record('account.status_changed', $lockedUser, [
                'from' => $oldStatus,
                'to' => 'inactive',
                'record' => 'instructor_account',
                'profile_id' => $instructor->id,
            ], $request->user(), $request);
        });

        return redirect()->route('instructors.index')->with('success', 'Instructor account deactivated successfully.');
    }
}
