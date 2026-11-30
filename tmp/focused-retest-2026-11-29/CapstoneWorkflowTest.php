<?php

use App\Models\{AttendanceLog, AttendanceScanAudit, AuditLog, Role, ScannerTerminal, SchoolEvent, OfficeUnit, User};
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\ScannerAttendanceFixtures;
use Tests\TestCase;

final class CapstoneWorkflowTest extends TestCase
{
    use RefreshDatabase, ScannerAttendanceFixtures;

    private function actor(string $role): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => $role])->id]);
    }

    private function saveObservation(string $id, mixed $data): void
    {
        file_put_contents(__DIR__."/$id.json", json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    public function test_tc06_unregistered_and_registered_terminal(): void
    {
        $this->studentWithSchedule();
        $this->travelTo(Carbon::parse('2026-08-10 08:05', 'Asia/Manila'));
        $this->actingAs($this->actor('admin'))->withSession(['scanner_terminal_id' => 99999])
            ->postJson(route('attendance-scanner.scan'), ['qr_code'=>'STU-001'])
            ->assertForbidden()->assertJsonPath('message','Select an active registered scanner terminal before scanning.');
        $this->assertDatabaseCount('attendance_logs', 0);
        $terminal = ScannerTerminal::create(['name'=>'Capstone', 'location'=>'Lab']);
        $this->withSession(['scanner_terminal_id'=>$terminal->id])->postJson(route('attendance-scanner.scan'), ['qr_code'=>'STU-001'])->assertCreated();
        $this->assertDatabaseCount('attendance_logs', 1);
    }

    public function test_tc07_correction_and_deletion_preserve_auditable_original_values(): void
    {
        [$student, $schedule] = $this->studentWithSchedule();
        $this->travelTo(Carbon::parse('2026-08-10 08:05', 'Asia/Manila'));
        $terminal = ScannerTerminal::create(['name'=>'QA', 'location'=>'Original lab']);
        $admin = $this->actor('admin');
        $this->actingAs($admin)->withSession(['scanner_terminal_id'=>$terminal->id,'auth.password_confirmed_at'=>now()->timestamp])
            ->postJson(route('attendance-scanner.scan'), ['qr_code'=>'STU-001'])->assertCreated();
        $log = AttendanceLog::sole();
        $this->patch(route('attendance-logs.update',$log), ['user_id'=>$student->id,'schedule_id'=>$schedule->id,'attendance_type'=>'time_in','scan_time'=>'2026-08-10 08:18','scanner_location'=>'Corrected lab'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->delete(route('attendance-logs.destroy',$log))->assertRedirect()->assertSessionHasNoErrors();
        $events = AuditLog::whereIn('action',['attendance.corrected','record.voided'])->get(['action','metadata','actor_id','subject_type','subject_id','created_at']);
        $this->assertSame(2, $events->where('actor_id', $admin->id)->count());
        $this->assertSame(2, $events->where('subject_id', $log->id)->count());
        $this->assertTrue($events->every(fn ($event) => $event->created_at !== null));
        $observed = ['audit'=>$events, 'retained_state'=>$log->fresh()?->record_state, 'original_scan_count'=>AttendanceScanAudit::where('attendance_log_id',$log->id)->count()];
        $this->saveObservation('TC-07',$observed);
        $this->assertSame(1,$observed['original_scan_count']);
        $this->assertCount(2,$events);
        $this->assertStringContainsString('Original lab',$events->toJson(),'Original scanner location must be recoverable from the correction audit.');
    }

    public function test_tc08_instructor_and_staff_cannot_modify_scanned_row(): void
    {
        [$student, $schedule] = $this->studentWithSchedule();
        $log = app(App\Services\QrAttendanceService::class)->record('STU-001','Lab',Carbon::parse('2026-08-10 08:05','Asia/Manila'));
        foreach (['instructor','staff'] as $role) {
            $this->actingAs($this->actor($role))->withSession(['auth.password_confirmed_at'=>time()]);
            $this->get(route('attendance-logs.index'))->assertForbidden();
            $this->patchJson(route('attendance-logs.update',$log),['remarks'=>'QA'])->assertForbidden();
            $this->deleteJson(route('attendance-logs.destroy',$log))->assertForbidden();
        }
        $this->assertDatabaseHas('attendance_logs',['id'=>$log->id,'user_id'=>$student->id,'schedule_id'=>$schedule->id]);
    }

    public function test_tc17_event_and_office_lifecycle(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->actingAs($this->actor('admin'))->withSession(['auth.password_confirmed_at'=>now()->timestamp]);
        $data = ['title'=>'QA event','starts_at'=>now()->addDays(2)->toDateTimeString(),'ends_at'=>now()->addDays(3)->toDateTimeString(),'attendance_mode'=>'unchanged','target_scope'=>'school'];
        $this->post(route('school-events.store'),$data)->assertSessionHasNoErrors();
        $event = SchoolEvent::whereTitle('QA event')->sole();
        $this->patch(route('school-events.publish',$event))->assertSessionHasNoErrors();
        $this->assertSame('published',$event->fresh()->status);
        $data['title'] = 'Updated event';
        $this->put(route('school-events.update',$event),$data)->assertSessionHasNoErrors();
        $this->assertSame('Updated event',$event->fresh()->title);
        $this->delete(route('school-events.destroy',$event))->assertSessionHasNoErrors();
        $office = ['name'=>'QA office','code'=>'QA','is_active'=>true];
        $this->post(route('office-units.store'),$office)->assertSessionHasNoErrors();
        $unit = OfficeUnit::whereCode('QA')->sole();
        $office['name'] = 'Updated office';
        $this->patch(route('office-units.update',$unit),$office)->assertSessionHasNoErrors();
        $this->assertSame('Updated office',$unit->fresh()->name);
        $this->delete(route('office-units.destroy',$unit))->assertSessionHasNoErrors();
        $this->saveObservation('TC-17',['event'=>$event->fresh()?->status,'office_active'=>$unit->fresh()?->is_active,'actions'=>AuditLog::whereIn('subject_type',[SchoolEvent::class,OfficeUnit::class])->pluck('action')]);
        $this->assertNull($event->fresh(),'The planned case calls for deletion of the synthetic event.');
        $this->assertNull($unit->fresh());
    }

    public function test_tc10_filtered_export_files(): void
    {
        $target=$this->createPersonnel('staff','QA-TARGET');
        $this->createPersonnel('instructor','QA-EXCLUDE');
        $date=Carbon::parse('2026-08-10 08:00','Asia/Manila');
        app(App\Services\QrAttendanceService::class)->record('QA-TARGET','Lab',$date);
        $service=app(App\Services\PersonnelAttendanceReportService::class);
        $report=$service->getDailyReport($date,['office_unit_id'=>$target->nonTeachingStaff->office_unit_id,'personnel_type'=>'staff']);
        $this->assertSame([$target->id],$report['rows']->pluck('user_id')->all());
        $renderer=app(App\Services\DailyPersonnelAttendanceExportService::class);
        foreach (['pdf','xlsx'] as $format) file_put_contents(__DIR__.'/TC-10.'.$format,$renderer->$format($report));
        $sheet=PhpOffice\PhpSpreadsheet\IOFactory::load(__DIR__.'/TC-10.xlsx')->getActiveSheet();
        $this->assertStringContainsString('Staff', (string)$sheet->getCell('A7')->getValue());
        $this->assertSame('8:00 AM',(string)$sheet->getCell('B7')->getValue());
    }
}
