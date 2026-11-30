<?php

use App\Models\AttendanceLog;
use App\Models\AttendanceScanAudit;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\ScannerTerminal;
use App\Models\SecurityFlag;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\ScannerAttendanceFixtures;
use Tests\TestCase;

class CorrectiveVerificationTest extends TestCase
{
    use RefreshDatabase, ScannerAttendanceFixtures;

    private function operator(): void
    {
        $admin = $this->createUser(['role_id' => Role::firstOrCreate(['role_name' => 'admin'])->id]);
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    }

    public function test_scanned_row_corrections_and_void_preserve_previous_values(): void
    {
        [$student, $schedule] = $this->studentWithSchedule();
        $this->travelTo(Carbon::parse('2026-08-10 08:05', 'Asia/Manila'));
        $this->operator();
        $terminal = ScannerTerminal::create(['name' => 'QA', 'location' => 'Original lab']);
        $this->withSession(['scanner_terminal_id' => $terminal->id])->postJson(route('attendance-scanner.scan'), ['qr_code' => 'STU-001'])->assertCreated();
        $log = AttendanceLog::sole();
        $originalScan = AttendanceScanAudit::sole()->getAttributes();
        $data = ['user_id' => $student->id, 'schedule_id' => $schedule->id, 'attendance_type' => 'time_in',
            'scan_time' => '2026-08-10 08:18', 'scanner_location' => 'Corrected lab', 'remarks' => 'Private note'];
        $this->patch(route('attendance-logs.update', $log), $data)->assertSessionHasNoErrors()->assertRedirect();
        $correction = AuditLog::where('action', 'attendance.corrected')->sole();
        $this->assertSame(auth()->id(), $correction->actor_id);
        $this->assertSame($log->id, $correction->subject_id);
        $this->assertSame('Original lab', $correction->metadata['before']['scanner_location']);
        $this->assertSame('2026-08-10 08:05:00', $correction->metadata['before']['scan_time']);
        $this->assertSame('Corrected lab', $correction->metadata['after']['scanner_location']);
        $this->assertSame('2026-08-10 08:18:00', $correction->metadata['after']['scan_time']);
        $this->assertStringNotContainsString('Private note', json_encode($correction->metadata));
        $data['scanner_location'] = null;
        $this->patch(route('attendance-logs.update', $log), $data)->assertSessionHasNoErrors();
        $second = AuditLog::where('action', 'attendance.corrected')->latest('id')->firstOrFail();
        $this->assertSame($correction->metadata['after'], $second->metadata['before']);
        $this->assertArrayHasKey('scanner_location', $second->metadata['after']);
        $this->assertNull($second->metadata['after']['scanner_location']);
        $this->delete(route('attendance-logs.destroy', $log))->assertRedirect();
        $void = AuditLog::where('action', 'record.voided')->sole();
        $this->assertSame($second->metadata['after'], $void->metadata['before']);
        $this->assertSame('voided', $void->metadata['after']['record_state']);
        $this->assertSame(0, AttendanceLog::canonical()->count());
        $this->assertSame($originalScan, AttendanceScanAudit::sole()->getAttributes());
        file_put_contents(__DIR__.'/attendance-audit.json', json_encode([$correction->metadata, $second->metadata, $void->metadata], JSON_PRETTY_PRINT));
        $this->mock(AuditLogger::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('Synthetic write failure'));
        $this->withoutExceptionHandling();
        try {
            $data['scanner_location'] = 'Should roll back';
            $this->patch(route('attendance-logs.update', $log), $data);
            $this->fail('The audit failure did not propagate.');
        } catch (RuntimeException $error) {
            $this->assertSame('Synthetic write failure', $error->getMessage());
        }
        $this->assertNull($log->fresh()->scanner_location);
    }

    public function test_report_files_from_instructor_download_and_recovery_across_roles(): void
    {
        [$student, $schedule] = $this->studentWithSchedule();
        $teacher = $schedule->instructor->user;
        $staff = $this->createPersonnel('staff', 'QA-STAFF');
        $codes = [];
        foreach ([$student, $teacher, $staff] as $user) {
            $this->assertSame(0, $user->qrCredentials()->count());
            $card = $this->actingAs($user)->getJson(route('id-card.show'))->assertOk();
            $value = $card->json('qr_code');
            $this->assertStringStartsWith('IQAMS-', $value);
            $this->assertSame(hash('sha256', $value), $user->qrCredentials()->sole()->code_hash);
            $this->getJson(route('id-card.show'))->assertOk()->assertJsonPath('qr_code', $value);
            $codes[] = $value;
        }
        $this->assertCount(3, array_unique($codes));
        $at = Carbon::parse('2026-08-10 08:05', 'Asia/Manila');
        $this->travelTo($at);
        app(App\Services\QrAttendanceService::class)->record($codes[0], 'QA lab', $at);
        $this->actingAs($teacher)->get(route('instructor.schedule.attendance.view', $schedule))->assertOk()
            ->assertSee('name="format"', false)->assertSee('value="xlsx"', false);
        $url = route('instructor.schedule.attendance.download', $schedule);
        foreach (['meeting' => 'date=2026-08-10', 'range' => 'start=2026-08-10&end=2026-08-10'] as $kind => $query) {
            $response = $this->get($url.'?format=xlsx&'.$query)->assertOk()
                ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $path = __DIR__.'/TC-09-'.$kind.'.xlsx';
            file_put_contents($path, $response->getContent());
            $book = PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $sheet = $book->getActiveSheet();
            $this->assertSame('STU-001', $sheet->getCell($kind === 'meeting' ? 'A3' : 'A2')->getValue());
            $this->assertSame('Present', $sheet->getCell($kind === 'meeting' ? 'D3' : 'C2')->getValue());
            $this->assertSame(1, $sheet->getCell($kind === 'meeting' ? 'A6' : 'D2')->getValue());
            $book->disconnectWorksheets();
        }
    }
    public function test_terminal_management_and_read_only_scan_history(): void
    {
        $this->operator();
        $this->post(route('scanner-security.terminals.store'), ['name'=>'QA', 'location'=>'Gate'])->assertRedirect()->assertSessionHasNoErrors();
        $terminal = ScannerTerminal::whereName('QA')->sole();
        $this->patch(route('scanner-security.terminals.update', $terminal), ['name'=>'Updated', 'location'=>'Office', 'is_active'=>true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Office', $terminal->fresh()->location);
        $scan = AttendanceScanAudit::create(['outcome'=>'invalid', 'scanner_terminal_id'=>$terminal->id]);
        $before = $scan->fresh()->getAttributes();
        $flag = SecurityFlag::create(['severity'=>'medium', 'category'=>'repeated_invalid_scans', 'deduplication_key'=>'capstone',
            'evidence'=>'Synthetic', 'detected_at'=>now(), 'attendance_scan_audit_id'=>$scan->id]);
        $this->patch(route('scanner-security.flags.update', $flag), ['status'=>'reviewed'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('reviewed', $flag->fresh()->status);
        $this->assertSame(auth()->id(), $flag->fresh()->reviewed_by);
        $page = $this->get(route('scanner-security.index'))->assertOk();
        $dom = new DOMDocument();
        $dom->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $table = $xpath->query("//h3[normalize-space()='Immutable scan audit trail']/following::table[1]")->item(0);
        $this->assertNotNull($table);
        $this->assertStringContainsString('invalid', strtolower($table->textContent));
        $this->assertSame(0, $xpath->query('.//form|.//button|.//input|.//a', $table)->length);
        $this->patchJson('/scanner-security/audits/'.$scan->id, ['outcome'=>'recorded'])->assertNotFound();
        $this->deleteJson('/scanner-security/audits/'.$scan->id)->assertNotFound();
        $this->assertSame($before, $scan->fresh()->getAttributes());
    }
}
