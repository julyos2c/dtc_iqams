<?php

namespace Tests\Feature;

use App\Models\AttendanceScanAudit;
use App\Models\Course;
use App\Models\Department;
use App\Models\Role;
use App\Models\ScannerTerminal;
use App\Models\SecurityFlag;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QrAdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_id_card_endpoint_is_protected_and_returns_a_qr_payload(): void
    {
        $admin = $this->user('admin');
        $student = $this->student();
        app(\App\Services\QrCredentialService::class)->issue($student->user, $admin);

        $this->actingAs($admin)->getJson(route('admin.id-card.show', $student->user))
            ->assertOk()
            ->assertJsonStructure(['name', 'identifier', 'qr_code', 'avatar_url', 'logo_url', 'department', 'course', 'section', 'office']);

        $this->actingAs($this->user('student'))->getJson(route('admin.id-card.show', $student->user))
            ->assertForbidden();
    }

    public function test_scan_audit_trail_uses_related_names_and_handles_missing_references(): void
    {
        $admin = $this->user('admin');
        $admin->update(['name' => 'Audit Administrator']);
        $student = $this->user('student');
        $student->update(['name' => 'Audited Student']);
        $terminal = ScannerTerminal::create(['name' => 'North Gate Scanner', 'location' => 'North Gate']);

        $audit = AttendanceScanAudit::create([
            'user_id' => $student->id,
            'admin_id' => $admin->id,
            'scanner_terminal_id' => $terminal->id,
            'outcome' => 'recorded',
        ]);
        AttendanceScanAudit::create(['outcome' => 'invalid']);
        SecurityFlag::create([
            'severity' => 'medium',
            'category' => 'repeated_user_rejections',
            'user_id' => $student->id,
            'scanner_terminal_id' => $terminal->id,
            'attendance_scan_audit_id' => $audit->id,
            'deduplication_key' => 'known-user-flag',
            'evidence' => 'Known user flag evidence',
            'detected_at' => now(),
        ]);
        SecurityFlag::create([
            'severity' => 'medium',
            'category' => 'repeated_invalid_scans',
            'deduplication_key' => 'unknown-user-flag',
            'evidence' => 'Unknown user flag evidence',
            'detected_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('scanner-security.index'));

        $response->assertOk()
            ->assertSee('Audited Student')
            ->assertSee('Audit Administrator')
            ->assertSee('North Gate Scanner')
            ->assertSee('Known user flag evidence')
            ->assertSee('Audit #'.$audit->id)
            ->assertSee('Unknown user flag evidence');

        $document = new \DOMDocument();
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $auditRows = "//tr[td[normalize-space(.)='Audited Student'] and td[normalize-space(.)='Audit Administrator']]";
        $this->assertSame(1, $xpath->query($auditRows)->length);
        $this->assertSame(1, $xpath->query($auditRows."/td[normalize-space(.)='North Gate Scanner']")->length);
        $this->assertGreaterThan(0, $xpath->query("//tr[td[contains(.,'Unknown user flag evidence')]]/td[normalize-space(.)='—']")->length);
        foreach ([$student->id, $admin->id, $terminal->id] as $id) {
            $this->assertSame(0, $xpath->query("//td[normalize-space(.)='$id']")->length);
        }
    }

    public function test_revoke_and_reissue_preserve_identity_and_reject_old_codes(): void
    {
        $admin = $this->user('admin');
        $student = $this->student();
        $service = app(\App\Services\QrCredentialService::class);
        $old = $service->plainText($service->issue($student->user, $admin));
        $this->actingAs($admin)->getJson(route('admin.qr.show', $student->user))
            ->assertOk()->assertJsonPath('version', 1)->assertJsonPath('total_reissuances', 0)
            ->assertJsonCount(0, 'revocation_history')->assertJsonMissingPath('qr_code');
        $this->actingAs($admin)->postJson(route('admin.qr.revoke', $student->user), ['reason' => 'Lost ID'])->assertOk();
        $this->assertDatabaseHas('qr_credentials', ['user_id' => $student->user_id, 'status' => 'revoked', 'revocation_reason' => 'Lost ID']);
        $this->actingAs($admin)->getJson(route('admin.id-card.show', $student->user))->assertUnprocessable();
        try {
            app(\App\Services\QrIdentityResolver::class)->resolve($old);
            $this->fail('Revoked QR was accepted');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString('revoked or replaced', $e->getMessage());
        }
        $before = $student->user->qrCredentials()->sole()->getAttributes();
        $this->actingAs($admin)->postJson(route('admin.qr.reissue', $student->user))->assertJsonValidationErrors('reason');
        $this->postJson(route('admin.qr.reissue', $student->user), ['reason' => 'arbitrary'])->assertJsonValidationErrors('reason');
        $this->actingAs($student->user)->postJson(route('admin.qr.reissue', $student->user), ['reason' => 'Lost ID'])->assertForbidden();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'qr.regenerated']);
        $this->assertSame(0, $student->user->qrCredentials()->where('status', 'active')->count());

        $this->actingAs($admin)->postJson(route('admin.qr.reissue', $student->user), ['reason' => 'Damaged ID'])->assertOk();
        $audit = \App\Models\AuditLog::where('action', 'qr.regenerated')->sole();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($student->user_id, $audit->subject_id);
        $this->assertSame('admin.qr.reissue', $audit->route_name);
        $this->assertSame(['reason' => 'Damaged ID', 'previous_status' => 'revoked', 'updated_status' => 'active'], $audit->metadata);
        $this->assertSame($before, $student->user->qrCredentials()->where('status', 'revoked')->sole()->getAttributes());
        $this->assertSame($admin->id, $student->user->qrCredentials()->where('status', 'active')->sole()->issued_by);
        $this->assertStringNotContainsString($old, json_encode($audit->metadata));
        $this->actingAs($admin)->getJson(route('admin.qr.show', $student->user))
            ->assertOk()->assertJsonPath('version', 2)->assertJsonPath('total_reissuances', 1)
            ->assertJsonCount(1, 'revocation_history')->assertJsonPath('revocation_history.0.reason', 'Lost ID')
            ->assertJsonPath('revocation_history.0.administrator', $admin->name)->assertJsonMissingPath('qr_code');
        $new = $service->plainText($service->activeFor($student->user));
        $this->assertNotSame($old, $new);
        try {
            app(\App\Services\QrIdentityResolver::class)->resolve($old);
            $this->fail('The old value resolved after replacement.');
        } catch (\Illuminate\Validation\ValidationException $error) {
            $this->assertStringContainsString('revoked', $error->getMessage());
        }
        $this->assertSame($student->user_id, app(\App\Services\QrIdentityResolver::class)->resolve($new)->id);
        $this->assertSame(1, $student->user->qrCredentials()->where('status', 'active')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'qr.revoked', 'actor_id' => $admin->id, 'subject_id' => $student->user_id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'qr.regenerated', 'actor_id' => $admin->id, 'subject_id' => $student->user_id]);
        $this->actingAs($this->user('student'))->postJson(route('admin.qr.reissue', $student->user))->assertForbidden();
        $this->actingAs($this->user('student'))->postJson(route('admin.qr.revoke', $student->user), ['reason' => 'Lost ID'])->assertForbidden();
    }

    public function test_bulk_issue_route_is_removed_even_for_a_confirmed_admin(): void
    {
        $this->actingAs($this->user('admin'))->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->post('/scanner-security/qr/batch')->assertNotFound();
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('scanner-security.qr.batch'));
    }

    public function test_console_recovery_scope_and_repeat_execution(): void
    {
        $student = $this->student()->user;
        $instructor = $this->user('instructor');
        $staff = $this->user('staff');
        $admin = $this->user('admin');
        $inactive = $this->user('student');
        $inactive->update(['status' => 'inactive']);
        $service = app(\App\Services\QrCredentialService::class);
        $service->issue($staff, $admin);
        $service->revoke($staff, $admin, 'Lost ID');

        $this->artisan('qr:backfill-credentials')->expectsOutput('Issued 2 QR credential(s).')->assertSuccessful();
        $hashes = collect([$student, $instructor])->map(fn ($user) => $user->qrCredentials()->where('status', 'active')->sole()->code_hash);
        $this->assertCount(2, $hashes->unique());
        $this->assertSame(0, $staff->qrCredentials()->where('status', 'active')->count());
        $this->assertSame(1, $staff->qrCredentials()->where('status', 'revoked')->count());
        $this->assertSame(0, $admin->qrCredentials()->count());
        $this->assertSame(0, $inactive->qrCredentials()->count());
        $this->artisan('qr:backfill-credentials')->expectsOutput('Issued 0 QR credential(s).')->assertSuccessful();
    }

    public function test_service_guards_initial_issue_recovery_and_replacement(): void
    {
        $user = $this->student()->user;
        $admin = $this->user('admin');
        $service = app(\App\Services\QrCredentialService::class);
        $first = $service->activeFor($user);
        $this->assertSame($first->id, $service->activeFor($user)->id);
        $this->assertSame(1, $user->qrCredentials()->count());
        $service->revoke($user, $admin, 'Stolen ID');
        foreach ([fn () => $service->issue($user), fn () => $service->issue($user, $admin), fn () => $service->activeFor($user)] as $attempt) {
            try {
                $attempt();
                $this->fail('Ordinary issuance accepted revoked history.');
            } catch (\Illuminate\Validation\ValidationException $error) {
                $this->assertArrayHasKey('qr_code', $error->errors());
            }
        }
        try {
            $service->regenerate($user, $user, 'Lost ID');
            $this->fail('A non-administrator replaced a revoked credential.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertSame(0, $user->qrCredentials()->where('status', 'active')->count());

        $inactive = $this->user('instructor');
        $inactive->update(['status' => 'inactive']);
        foreach ([fn () => $service->issue($inactive), fn () => $service->activeFor($inactive), fn () => $service->regenerate($inactive, $admin, 'Lost ID')] as $attempt) {
            try {
                $attempt();
                $this->fail('An inactive account received a credential.');
            } catch (\Illuminate\Validation\ValidationException $error) {
                $this->assertArrayHasKey('qr_code', $error->errors());
            }
        }
        $this->assertSame(0, $inactive->qrCredentials()->count());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'qr.regenerated']);
    }

    public function test_scanner_administrator_replacement_records_reason_and_keeps_revocation(): void
    {
        $admin = $this->user('admin');
        $user = $this->student()->user;
        $service = app(\App\Services\QrCredentialService::class);
        $old = $service->issue($user);
        $service->revoke($user, $admin, 'Lost ID');
        $url = route('scanner-security.qr.regenerate', $user);

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->postJson($url)->assertJsonValidationErrors('reason');
        $this->post($url, ['reason' => 'Lost ID'])->assertRedirect()->assertSessionHasNoErrors();
        $event = \App\Models\AuditLog::where('action', 'qr.regenerated')->sole();
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame($user->id, $event->subject_id);
        $this->assertSame('Lost ID', $event->metadata['reason']);
        $this->assertSame('revoked', $old->fresh()->status);
        $this->assertSame(1, $user->qrCredentials()->where('status', 'active')->count());
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::findByName($role, 'web')->id]);
    }

    private function student(string $studentNo = 'QR-STUDENT'): Student
    {
        $department = Department::firstOrCreate(['department_code' => 'QR'], ['department_name' => 'QR Department']);
        $course = Course::firstOrCreate(['course_code' => 'QR101'], ['department_id' => $department->id, 'course_name' => 'QR Course']);
        $section = Section::firstOrCreate(['course_id' => $course->id, 'section_name' => 'QR-A'], ['school_year' => '2026-2027', 'semester' => '1st']);
        $user = $this->user('student');

        return Student::create([
            'user_id' => $user->id, 'student_no' => $studentNo, 'first_name' => 'QR', 'last_name' => 'Student',
            'course_id' => $course->id, 'section_id' => $section->id, 'status' => 'active',
        ])->load('user');
    }
}
