<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\Role;
use App\Models\ScannerTerminal;
use App\Models\SecurityFlag;
use App\Models\Student;
use App\Models\User;
use App\Services\QrCredentialService;
use App\Services\QrIdentityResolver;
use App\Services\RoleAssignmentService;
use App\Services\ScanSecurityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StaticQrSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_preview_requires_the_flag_operator_and_active_terminal(): void
    {
        [, $admin] = $this->users();
        $terminal = ScannerTerminal::create(['name' => 'Preview', 'location' => 'Test']);
        $url = route('attendance-scanner.preview-context');
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($admin)->getJson($url)->assertForbidden();
        $this->withSession(['scanner_terminal_id' => $terminal->id])->getJson($url)->assertNotFound();
        $this->get(route('attendance-scanner.index'))->assertOk()->assertViewIs('attendance-scanner.index');
        config(['attendance.scanner_queue_preview' => true]);
        $this->get(route('attendance-scanner.index'))->assertRedirect(route('attendance-scanner.preview'));
        $this->get(route('attendance-scanner.preview'))->assertOk();
        $reply = $this->getJson($url)->assertOk()->assertJsonPath('mode', 'preview')
            ->assertJsonPath('terminal_id', $terminal->id);
        $this->getJson($url)->assertJsonPath('offline_session_id', $reply->json('offline_session_id'));
        $this->app['env'] = 'production';
        $this->getJson($url)->assertNotFound();
        $this->get(route('attendance-scanner.preview'))->assertNotFound();
        $this->assertDatabaseCount('attendance_logs', 0);
    }

    public function test_random_credentials_are_hashed_at_rest_and_can_be_revoked_and_replaced(): void
    {
        [$student, $admin] = $this->users();
        $service = app(QrCredentialService::class);
        $first = $service->issue($student, $admin);
        $plain = $service->plainText($first);

        $this->assertStringStartsWith('IQAMS-', $plain);
        $this->assertSame(hash('sha256', $plain), $first->code_hash);
        $this->assertStringNotContainsString($student->username, $plain);

        $replacement = $service->regenerate($student, $admin, 'Lost ID');
        $this->assertSame('revoked', $first->fresh()->status);
        $this->assertSame('active', $replacement->status);
        $this->assertNotSame($plain, $service->plainText($replacement));
    }

    public function test_rejected_role_change_preserves_active_credentials(): void
    {
        [$student, $admin] = $this->users();
        $credential = app(QrCredentialService::class)->issue($student, $admin);
        try {
            app(RoleAssignmentService::class)->assign($student, 'admin', $admin);
            $this->fail('Role reassignment should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $this->assertSame('active', $credential->fresh()->status);
        $this->assertTrue($student->fresh()->hasRole('student'));
    }

    public function test_scan_is_audited_and_does_not_trust_a_client_location(): void
    {
        [$student, $admin] = $this->users();
        $credential = app(QrCredentialService::class)->issue($student, $admin);
        $terminal = ScannerTerminal::create(['name' => 'Gate PC', 'location' => 'Main Gate']);

        $this->actingAs($admin)->withSession(['scanner_terminal_id' => $terminal->id])
            ->postJson(route('attendance-scanner.scan'), [
                'qr_code' => app(QrCredentialService::class)->plainText($credential),
                'scanner_location' => 'Forged location',
            ])->assertUnprocessable()->assertJsonPath('person.id', $student->id);

        $this->assertDatabaseCount('attendance_logs', 0);
        $this->assertDatabaseHas('attendance_scan_audits', [
            'user_id' => $student->id, 'admin_id' => $admin->id,
            'scanner_terminal_id' => $terminal->id, 'location' => 'Main Gate', 'outcome' => 'rejected',
        ]);
    }

    public function test_repeated_invalid_scans_create_an_anomaly_flag(): void
    {
        [, $admin] = $this->users();
        $terminal = ScannerTerminal::create(['name' => 'Gate PC', 'location' => 'Main Gate']);
        config(['attendance.invalid_scan_threshold' => 2]);
        $this->actingAs($admin)->withSession(['scanner_terminal_id' => $terminal->id]);

        $this->postJson(route('attendance-scanner.scan'), ['qr_code' => 'INVALID-ONE'])->assertUnprocessable();
        $this->postJson(route('attendance-scanner.scan'), ['qr_code' => 'INVALID-TWO'])->assertUnprocessable();
        $this->assertDatabaseHas('security_flags', ['category' => 'repeated_invalid_scans', 'status' => 'open']);
        $this->postJson(route('attendance-scanner.scan'), ['qr_code' => 'INVALID-THREE'])->assertUnprocessable();
        $warning = $admin->unreadNotifications()->where('type', \App\Notifications\SecurityFlagNotification::class)->sole();
        $this->get(route('scanner-security.index'))->assertOk()->assertSee('Scanner warning:');
        $this->getJson(route('notifications.activity'))->assertOk()->assertJsonPath('flags', 1)
            ->assertSee('Scanner warning:');
        $this->get(route('scanner-security.index'), ['X-IQAMS-Fragment' => 'flags'])
            ->assertOk()->assertSee('Repeated Invalid Scans')->assertDontSee('Registered terminals');
        $this->post(route('notifications.open', $warning->id))->assertRedirect(route('scanner-security.index').'#security-flags');
        $this->assertNotNull($warning->fresh()->read_at);
        $this->post(route('notifications.clear'))->assertRedirect();
        $this->assertDatabaseMissing('notifications', ['id' => $warning->id]);
        $this->getJson(route('notifications.activity'))->assertOk()->assertJsonPath('flags', 1)->assertDontSee('Scanner warning:');
        $this->assertDatabaseHas('security_flags', ['id' => $warning->data['flag_id'], 'status' => 'open']);
    }

    public function test_repeated_known_user_rejections_across_terminals_create_one_flag(): void
    {
        [$student, $admin] = $this->users();
        $firstTerminal = ScannerTerminal::create(['name' => 'North Gate', 'location' => 'North Gate']);
        $secondTerminal = ScannerTerminal::create(['name' => 'South Gate', 'location' => 'South Gate']);
        $request = Request::create('/attendance-scanner/scan', 'POST');
        $request->setUserResolver(fn () => $admin);
        $service = app(ScanSecurityService::class);
        config(['attendance.invalid_scan_threshold' => 5]);
        Carbon::setTestNow('2026-09-06 10:00:00');

        try {
            foreach (range(1, 4) as $attempt) {
                $request->attributes->set('scanner_terminal', $attempt % 2 ? $firstTerminal : $secondTerminal);
                $service->audit($request, 'rejected', ['user_id' => $student->id]);
            }
            $this->assertDatabaseMissing('security_flags', ['category' => 'repeated_user_rejections']);

            Carbon::setTestNow('2026-09-06 10:02:00');
            $request->attributes->set('scanner_terminal', $firstTerminal);
            $service->audit($request, 'rejected', ['user_id' => $student->id]);
            $this->assertDatabaseMissing('security_flags', ['category' => 'repeated_user_rejections']);

            foreach (range(1, 4) as $attempt) {
                $request->attributes->set('scanner_terminal', $attempt % 2 ? $secondTerminal : $firstTerminal);
                $service->audit($request, 'rejected', ['user_id' => $student->id]);
            }

            $this->assertSame(1, SecurityFlag::where('category', 'repeated_user_rejections')->count());
            $this->assertDatabaseHas('security_flags', [
                'category' => 'repeated_user_rejections',
                'user_id' => $student->id,
                'severity' => 'medium',
                'status' => 'open',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    private function users(): array
    {
        $studentRole = Role::firstOrCreate(['role_name' => 'student']);
        $adminRole = Role::firstOrCreate(['role_name' => 'admin']);
        $department = Department::create(['department_code' => 'SEC', 'department_name' => 'Security']);
        $course = Course::create(['department_id' => $department->id, 'course_code' => 'BSSEC', 'course_name' => 'Security']);
        $student = User::factory()->create(['role_id' => $studentRole->id, 'username' => 'STU-SEC-1', 'status' => 'active']);
        Student::create(['user_id' => $student->id, 'student_no' => 'STU-SEC-1', 'first_name' => 'Secure', 'last_name' => 'Student', 'course_id' => $course->id, 'qr_code' => 'LEGACY-SEC-1', 'status' => 'active']);
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'status' => 'active']);

        return [$student, $admin];
    }
}
