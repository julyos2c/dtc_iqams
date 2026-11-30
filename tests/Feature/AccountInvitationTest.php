<?php

namespace Tests\Feature;

use App\Jobs\SendPasswordResetLink;
use App\Models\Course;
use App\Models\Department;
use App\Models\Instructor;
use App\Models\OfficeUnit;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use App\Services\EnrollmentReviewService;
use App\Services\EnrollmentWorkflow;
use App\Services\InstructorEnrollmentService;
use App\Services\QrCredentialService;
use App\Services\SubjectRosterService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountInvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_account_listing_pages_do_not_render_credentials_without_a_flash_message(): void
    {
        $admin = $this->user('admin');

        foreach ([
            'students.index',
            'instructors.index',
            'non-teaching-staff.index',
        ] as $route) {
            $this->actingAs($admin)
                ->get(route($route))
                ->assertOk()
                ->assertDontSee('legacy-secret');
        }
    }

    public function test_users_can_be_created_without_profile_photos(): void
    {
        $admin = $this->user('admin');
        $department = Department::create(['department_code' => 'OPT', 'department_name' => 'Optional Photo Department']);
        $course = Course::create(['department_id' => $department->id, 'course_code' => 'OPT', 'course_name' => 'Optional Photo Course']);
        $section = Section::create(['course_id' => $course->id, 'section_name' => 'A', 'school_year' => '2026-2027', 'semester' => '1st']);
        $office = OfficeUnit::create(['code' => 'OPT', 'name' => 'Optional Photo Office', 'is_active' => true]);

        $this->approveStudent($admin, [
            'course_id' => $course->id, 'section_id' => $section->id, 'enrollment_type' => 'regular',
            'student_no' => 'OPT-STU', 'first_name' => 'Test', 'last_name' => 'Student', 'name_suffix' => 'Jr.', 'email' => 'optional.student@example.test',
        ]);
        $this->actingAs($admin)->post(route('instructors.store'), [
            'department_id' => $department->id, 'employee_no' => 'OPT-INS', 'first_name' => 'Test', 'last_name' => 'Instructor', 'email' => 'optional.instructor@example.test',
        ])->assertSessionHasNoErrors()->assertRedirect(route('instructors.index'));
        $this->actingAs($admin)->post(route('non-teaching-staff.store'), [
            'office_unit_id' => $office->id, 'employee_no' => 'OPT-STAFF', 'first_name' => 'Test', 'last_name' => 'Staff', 'email' => 'optional.staff@example.test',
        ])->assertSessionHasNoErrors()->assertRedirect(route('non-teaching-staff.index'));

        foreach (['OPT-STU', 'OPT-INS', 'OPT-STAFF'] as $username) {
            $this->assertNull(User::where('username', $username)->firstOrFail()->avatar_path);
        }
        $student = User::where('username', 'OPT-STU')->firstOrFail()->student;
        $this->assertSame('Test Student Jr.', $student->fullName());
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->put(route('students.update', $student), [
            'course_id' => $course->id, 'section_id' => $section->id, 'enrollment_type' => 'regular',
            'first_name' => 'Test', 'last_name' => 'Student', 'name_suffix' => 'III', 'status' => 'active',
        ]);
        $this->assertSame('Test Student III', $student->fresh()->fullName());
        $this->assertSame('Test Student III', $student->user->fresh()->name);
    }

    public function test_student_instructor_and_staff_creation_queue_private_activation_links_and_never_disclose_passwords(): void
    {
        Storage::fake('public');
        Queue::fake();
        Notification::fake();

        $admin = $this->user('admin');
        $department = Department::create(['department_code' => 'INV', 'department_name' => 'Invitation Department']);
        $course = Course::create(['department_id' => $department->id, 'course_code' => 'INV101', 'course_name' => 'Invitation Course']);
        $section = Section::create(['course_id' => $course->id, 'section_name' => 'A', 'school_year' => '2026-2027', 'semester' => '1st']);
        $officeUnit = OfficeUnit::create(['code' => 'INV', 'name' => 'Invitation Office', 'is_active' => true]);

        $result = $this->approveStudent($admin, [
            'course_id' => $course->id, 'section_id' => $section->id, 'enrollment_type' => 'regular',
            'student_no' => 'INV-STU-001', 'first_name' => 'Invited', 'last_name' => 'Student',
            'email' => 'invited.student@example.test',
        ]);
        $this->assertArrayNotHasKey('temporary_password', $result);
        $this->assertTrue($result['invitation_queued']);
        $this->assertSame('INV-STU-001', $result['username']);

        $student = User::where('username', 'INV-STU-001')->firstOrFail();
        $this->assertSame(1, $student->qrCredentials()->where('status', 'active')->count());
        $this->assertTrue($student->must_change_password);
        $this->assertNull($student->password_changed_at);
        $this->assertFalse(Hash::check('Student@INV-STU-001', $student->password), 'No guessable password may be assigned.');
        $this->assertNull($student->email_verified_at);
        Queue::assertPushed(SendPasswordResetLink::class, fn ($job) => $job->userId === $student->id);
        Notification::assertNothingSentTo($student);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.invitation_queued', 'subject_id' => $student->id]);

        foreach ([
            ['instructors.store', ['department_id' => $department->id, 'employee_no' => 'INV-INS-001', 'first_name' => 'Invited', 'last_name' => 'Instructor', 'email' => 'invited.instructor@example.test', 'avatar' => $this->avatar('instructor.png')], 'instructors.index', 'Instructor@INV-INS-001'],
            ['non-teaching-staff.store', ['office_unit_id' => $officeUnit->id, 'employee_no' => 'INV-STF-001', 'first_name' => 'Invited', 'last_name' => 'Staff', 'email' => 'invited.staff@example.test', 'avatar' => $this->avatar('staff.png')], 'non-teaching-staff.index', 'Staff@INV-STF-001'],
        ] as [$route, $payload, $index, $legacyPassword]) {
            Queue::fake();
            $response = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
                ->post(route($route), $payload)
                ->assertRedirect(route($index))
                ->assertSessionMissing('generated_password');
            $this->assertStringContainsString('activation email with a private password setup link has been queued', session('success'));

            $created = User::where('username', $payload['employee_no'])->firstOrFail();
            $this->assertSame(1, $created->qrCredentials()->where('status', 'active')->count());
            $this->assertTrue($created->must_change_password);
            $this->assertFalse(Hash::check($legacyPassword, $created->password), 'No guessable password may be assigned.');
            $this->assertNull($created->email_verified_at);
            Queue::assertPushed(SendPasswordResetLink::class, fn ($job) => $job->userId === $created->id);

            $this->actingAs($admin)->get(route($index))->assertOk()
                ->assertSee('Pending Activation')
                ->assertSee('Resend Activation Email')
                ->assertDontSee($legacyPassword);
            Notification::assertNothingSentTo($created);
        }
    }

    public function test_admin_reset_sends_a_link_without_revealing_or_choosing_a_password(): void
    {
        Queue::fake();
        $admin = $this->user('admin');
        $student = $this->user('student');
        $student->forceFill([
            'password' => Hash::make('Holder-chosen-1'),
            'must_change_password' => false,
            'password_changed_at' => now()->subDay(),
        ])->saveQuietly();

        $response = $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('students.index'))
            ->post(route('users.password.reset', $student))
            ->assertRedirect(route('students.index'))
            ->assertSessionMissing('generated_password');
        $this->assertStringContainsString('password reset link has been queued', session('success'));
        $this->assertStringNotContainsString('Holder-chosen-1', (string) session('success'));

        // A reset request alone never changes or reveals the holder's password.
        $fresh = $student->fresh();
        $this->assertTrue(Hash::check('Holder-chosen-1', $fresh->password));
        $this->assertFalse($fresh->must_change_password);
        $this->assertSame(0, (int) $fresh->session_version);
        Queue::assertPushed(SendPasswordResetLink::class, fn ($job) => $job->userId === $student->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.password_link_requested', 'subject_id' => $student->id]);
        $audit = DB::table('audit_logs')->where('action', 'account.password_link_requested')->where('subject_id', $student->id)->first();
        $this->assertStringNotContainsString('Holder-chosen-1', (string) $audit->metadata);
        $this->assertStringNotContainsString('token', strtolower((string) $audit->metadata));
    }

    public function test_admin_link_closes_a_legacy_guessable_temporary_password(): void
    {
        Queue::fake();
        $admin = $this->user('admin');
        $student = $this->user('student');
        $student->forceFill([
            'password' => Hash::make('Student@LEGACY-1'),
            'must_change_password' => true,
            'password_changed_at' => null,
        ])->saveQuietly();

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('students.index'))
            ->post(route('users.password.reset', $student))
            ->assertRedirect(route('students.index'));

        $fresh = $student->fresh();
        $this->assertFalse(Hash::check('Student@LEGACY-1', $fresh->password));
        $this->assertTrue($fresh->must_change_password);
        $this->assertSame(1, (int) $fresh->session_version, 'Sessions opened with the guessable password are revoked.');
        $this->assertStringContainsString('account activation link has been queued', session('success'));
        Queue::assertPushed(SendPasswordResetLink::class);
    }

    public function test_admin_password_links_are_rate_limited_per_account(): void
    {
        Queue::fake();
        $admin = $this->user('admin');
        $student = $this->user('student');

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
                ->post(route('users.password.reset', $student))->assertSessionHas('success');
        }
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('users.password.reset', $student))
            ->assertSessionHas('error');
        Queue::assertPushed(SendPasswordResetLink::class, 3);
    }

    private function user(string $role): User
    {
        return User::factory()->create([
            'role_id' => Role::findByName($role, 'web')->id,
            'status' => 'active',
        ]);
    }

    public function test_instructor_registration_preserves_approved_enrollment_and_queues_activation(): void
    {
        Queue::fake();
        Storage::fake('public');
        $admin = $this->user('admin');
        $department = Department::create(['department_code' => 'EMAIL', 'department_name' => 'Email test']);
        $course = Course::create(['department_id' => $department->id, 'course_code' => 'EMAIL', 'course_name' => 'Email test']);
        $section = Section::create(['course_id' => $course->id, 'section_name' => 'A', 'school_year' => '2026-2027', 'semester' => '1st']);
        $teacher = Instructor::create(['user_id' => $this->user('instructor')->id, 'department_id' => $department->id, 'employee_no' => 'EMAIL-INS', 'first_name' => 'Email', 'last_name' => 'Teacher']);
        $subject = Subject::create(['subject_code' => 'EMAIL', 'subject_name' => 'Email test', 'units' => 3]);
        $schedule = Schedule::create(['subject_id' => $subject->id, 'section_id' => $section->id, 'instructor_id' => $teacher->id, 'recurring_schedule_group_id' => (string) Str::uuid(), 'day' => 'monday', 'start_time' => '08:00', 'end_time' => '10:00', 'room' => '101']);

        $result = $this->approveStudent($admin, [
            'course_id' => $course->id, 'section_id' => $section->id,
            'enrollment_type' => 'irregular', 'enrollment_group_ids' => [$schedule->recurring_schedule_group_id],
            'student_no' => 'EMAIL-IRR', 'first_name' => 'Email', 'last_name' => 'Student',
            'email' => 'irregular@example.test', 'avatar' => $this->avatar('irregular.png'),
        ], $schedule);
        $this->assertArrayNotHasKey('temporary_password', $result);
        $this->assertTrue($result['invitation_queued']);
        $user = User::where('username', 'EMAIL-IRR')->firstOrFail();
        $this->assertSame('regular', $user->student->enrollment_type);
        $this->assertSame([$schedule->recurring_schedule_group_id], $user->student->scheduleEnrollments()->pluck('recurring_schedule_group_id')->all());
        $this->assertNull($user->email_verified_at);
        $this->assertFalse(Hash::check('Student@EMAIL-IRR', $user->password));
        Queue::assertPushed(SendPasswordResetLink::class, fn ($job) => $job->userId === $user->id);
    }

    public function test_failed_account_creation_does_not_queue_an_invitation(): void
    {
        Queue::fake();
        Notification::fake();
        Storage::fake('public');
        $admin = $this->user('admin');
        $office = OfficeUnit::create(['code' => 'FAIL', 'name' => 'Failure test', 'is_active' => true]);
        $this->mock(QrCredentialService::class, function ($mock): void {
            $mock->shouldReceive('issue')->once()->andThrow(new \RuntimeException('Synthetic account rollback'));
        });
        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->post(route('non-teaching-staff.store'), [
                'office_unit_id' => $office->id, 'employee_no' => 'EMAIL-FAIL', 'first_name' => 'Email', 'last_name' => 'Failure',
                'email' => 'failure@example.test', 'avatar' => $this->avatar('failure.png'),
            ]);
            $this->fail('Account creation should roll back.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic account rollback', $exception->getMessage());
        }
        $this->assertDatabaseMissing('users', ['username' => 'EMAIL-FAIL']);
        $this->assertCount(0, Storage::disk('public')->allFiles('avatars'));
        Queue::assertNothingPushed();
        Notification::assertNothingSent();
    }

    private function approveStudent(User $admin, array $details, ?Schedule $schedule = null): array
    {
        if (! $schedule) {
            $course = Course::findOrFail($details['course_id']);
            $teacher = Instructor::create(['user_id' => $this->user('instructor')->id, 'department_id' => $course->department_id,
                'employee_no' => 'APPROVAL-TEACHER', 'first_name' => 'Approval', 'last_name' => 'Teacher']);
            $subject = Subject::create(['subject_code' => 'APPROVAL', 'subject_name' => 'Approval subject', 'units' => 3]);
            $schedule = Schedule::create(['subject_id' => $subject->id, 'section_id' => $details['section_id'], 'instructor_id' => $teacher->id,
                'recurring_schedule_group_id' => (string) Str::uuid(), 'day' => 'monday', 'start_time' => '08:00', 'end_time' => '09:00', 'room' => 'Approval']);
        }
        DB::table('enrollment_workflow_states')->where('id', 1)->update(['enabled_at' => now()]);
        app(EnrollmentWorkflow::class)->refresh();
        $teacherUser = $schedule->instructor->user;
        $roster = app(SubjectRosterService::class)->roster($teacherUser, $schedule->recurring_schedule_group_id, true);
        $service = app(InstructorEnrollmentService::class);
        $entry = $service->addEntry($roster, $teacherUser, null, $details);
        $request = $service->submit($roster, $teacherUser, [['group_id' => $schedule->recurring_schedule_group_id, 'entry_ids' => [$entry->id], 'confirmed' => true]])->requests()->firstOrFail();

        return app(EnrollmentReviewService::class)->review($request, $admin, 'approved', null);
    }

    private function avatar(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='),
        );
    }
}
