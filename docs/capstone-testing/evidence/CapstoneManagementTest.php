<?php

use App\Models\{AttendanceLog, AttendanceScanAudit, AuditLog, Course, Department, Instructor, LeaveRequest, OfficeUnit, QrCredential, Role, ScannerTerminal, Schedule, Section, SecurityFlag, Subject, User};
use App\Services\{QrAttendanceService, QrCredentialService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\ScannerAttendanceFixtures;
use Tests\TestCase;

final class CapstoneManagementTest extends TestCase
{
    use RefreshDatabase, ScannerAttendanceFixtures;

    private function admin(): User
    {
        $user=User::factory()->create(['role_id'=>Role::firstOrCreate(['role_name'=>'admin'])->id]);
        $this->actingAs($user)->withSession(['auth.password_confirmed_at'=>now()->timestamp]);
        return $user;
    }

    public function test_tc01_login_destination_and_inactive_message(): void
    {
        [$student,$schedule]=$this->studentWithSchedule();
        $users=['admin'=>$this->admin(),'student'=>$student,'instructor'=>$schedule->instructor->user,'staff'=>$this->createPersonnel('staff','QA-STAFF')];
        foreach ($users as $role=>$user) {
            Illuminate\Support\Facades\Auth::logout();
            $this->post('/login',['user_id'=>$user->username,'password'=>'password'])->assertRedirect(route('dashboard'));
            $this->get(route('dashboard'))->assertRedirect(route($role.'.dashboard'));
            $this->get(route($role.'.dashboard'))->assertOk();
        }
        Illuminate\Support\Facades\Auth::logout();
        $student->update(['status'=>'inactive']);
        $this->post('/login',['user_id'=>$student->username,'password'=>'password'])->assertSessionHasErrors(['user_id'=>'This account is inactive. Please contact the administrator.']);
        $this->assertGuest();
    }

    public function test_tc05_duplicate_assignment_and_rejected_scan_audits(): void
    {
        [$student,$schedule]=$this->studentWithSchedule();
        $admin=$this->admin();
        $terminal=ScannerTerminal::create(['name'=>'QA','location'=>'Lab']);
        $this->withSession(['scanner_terminal_id'=>$terminal->id]);
        $service=app(QrCredentialService::class);
        $credential=$service->issue($student,$admin);
        $copy=$credential->replicate();
        $copy->user_id=$schedule->instructor->user_id;
        try { $copy->save(); $this->fail('Duplicate QR assignment succeeded'); }
        catch (Illuminate\Database\UniqueConstraintViolationException) {}
        $this->assertSame(1,QrCredential::where('code_hash',$credential->code_hash)->count());
        $raw=$service->plainText($credential);
        $service->revoke($student,$admin,'Synthetic verification');
        foreach ([$raw=>'revoked','QA-UNKNOWN'=>'invalid'] as $value=>$outcome) {
            $this->postJson(route('attendance-scanner.scan'),['qr_code'=>$value])->assertUnprocessable();
            $this->assertDatabaseHas('attendance_scan_audits',['outcome'=>$outcome,'scanner_terminal_id'=>$terminal->id]);
        }
        $this->assertDatabaseCount('attendance_logs',0);
    }

    public function test_tc09_instructor_excel_format(): void
    {
        [$student,$schedule]=$this->studentWithSchedule();
        app(QrAttendanceService::class)->record('STU-001','Lab',Carbon::parse('2026-08-10 08:04','Asia/Manila'));
        $response=$this->actingAs($schedule->instructor->user)->get(route('instructor.schedule.attendance.download',$schedule).'?date=2026-08-10&format=xlsx')->assertOk();
        $type=$response->headers->get('content-type');
        file_put_contents(__DIR__.'/TC-09.json',json_encode(['expected_rows'=>1,'present'=>1,'response_type'=>$type,'disposition'=>$response->headers->get('content-disposition')],JSON_PRETTY_PRINT));
        if ($type==='application/pdf') file_put_contents(__DIR__.'/TC-09.pdf',$response->getContent());
        $response->assertHeader('content-type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_tc13_academic_crud_and_history(): void
    {
        [$student,$initial]=$this->studentWithSchedule();
        $this->admin();
        $records=[];
        $add=function(string $route,string $model,array $data,string $field) use (&$records) {
            $this->post(route($route.'.store'),$data)->assertRedirect()->assertSessionHasNoErrors();
            $entity=$model::where($field,$data[$field])->sole();
            $data[$field].=' updated';
            $this->put(route($route.'.update',$entity),$data)->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($data[$field],$entity->fresh()->$field);
            $records[]=[$route,$entity];
            return $entity;
        };
        $d=$add('departments',Department::class,['department_code'=>'QA','department_name'=>'QA Department'],'department_name');
        $c=$add('courses',Course::class,['department_id'=>$d->id,'course_code'=>'QA','course_name'=>'QA Course'],'course_name');
        $section=$add('sections',Section::class,['course_id'=>$c->id,'section_name'=>'QA Section','school_year'=>'2026-2027','semester'=>'1st'],'section_name');
        $s=$add('subjects',Subject::class,['subject_code'=>'QA','subject_name'=>'QA Subject','units'=>3],'subject_name');
        $student->student->update(['course_id'=>$c->id,'section_id'=>$section->id]);
        $schedule=$add('schedules',Schedule::class,['subject_id'=>$s->id,'instructor_id'=>$initial->instructor_id,'section_id'=>$section->id,'days'=>['tuesday'],'start_time'=>'08:00','end_time'=>'09:00','room'=>'QA room'],'room');
        $log=app(QrAttendanceService::class)->record('STU-001','Lab',Carbon::parse('2026-08-11 08:03','Asia/Manila'));
        $this->assertSame($schedule->id,$log->schedule_id);
        $actions=[];
        foreach (array_reverse($records) as [$route,$entity]) {
            $this->delete(route($route.'.destroy',$entity))->assertRedirect()->assertSessionHasNoErrors();
            $this->assertNotNull($entity->fresh()->archived_at);
            $actions[$route]=AuditLog::where('subject_type',$entity->getMorphClass())->where('subject_id',$entity->id)->pluck('action')->all();
        }
        file_put_contents(__DIR__.'/TC-13.json',json_encode($actions,JSON_PRETTY_PRINT));
        foreach ($actions as $events) $this->assertGreaterThanOrEqual(3,count($events));
        $this->assertSame($schedule->id,$log->fresh()->schedule_id);
    }

    public function test_tc16_instructor_views_review(): void
    {
        $teacher=$this->createPersonnel('instructor','QA-LEAVE');
        $this->actingAs($teacher)->post(route('leave-requests.store'),['leave_type'=>'sick','start_date'=>'2026-12-01','end_date'=>'2026-12-01','reason'=>'QA leave'])->assertRedirect()->assertSessionHasNoErrors();
        $leave=LeaveRequest::where('user_id',$teacher->id)->sole();
        $this->assertSame('pending',$leave->status);
        $this->get(route('leave-requests.index'))->assertOk()->assertSee('Sick Leave')->assertSee('>Pending</span>',false);
        $admin=$this->admin();
        $this->patch(route('admin.leave-requests.update',$leave),['status'=>'approved','review_notes'=>'QA approved'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($admin->id,$leave->fresh()->reviewed_by);
        $this->actingAs($teacher)->get(route('leave-requests.index'))->assertOk()->assertSee('Sick Leave')->assertSee('>Approved</span>',false);
    }

    public function test_tc20_terminal_changes_and_review_preserve_scan(): void
    {
        $admin=$this->admin();
        $this->post(route('scanner-security.terminals.store'),['name'=>'QA','location'=>'Gate'])->assertRedirect()->assertSessionHasNoErrors();
        $terminal=ScannerTerminal::whereName('QA')->sole();
        $this->patch(route('scanner-security.terminals.update',$terminal),['name'=>'Updated','location'=>'Office','is_active'=>true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Office',$terminal->fresh()->location);
        $scan=AttendanceScanAudit::create(['outcome'=>'invalid','scanner_terminal_id'=>$terminal->id]);
        $flag=SecurityFlag::create(['severity'=>'medium','category'=>'repeated_invalid_scans','deduplication_key'=>'capstone','evidence'=>'Synthetic','detected_at'=>now(),'attendance_scan_audit_id'=>$scan->id]);
        $before=$scan->fresh()->getAttributes();
        $this->patch(route('scanner-security.flags.update',$flag),['status'=>'reviewed'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('reviewed',$flag->fresh()->status);
        $this->assertSame($admin->id,$flag->fresh()->reviewed_by);
        $this->assertSame($before,$scan->fresh()->getAttributes());
    }

    public function test_tc13_unreferenced_department_deletion(): void
    {
        $this->admin();
        $this->post(route('departments.store'),['department_code'=>'EMPTY','department_name'=>'Empty QA Department'])->assertRedirect()->assertSessionHasNoErrors();
        $empty=Department::where('department_code','EMPTY')->sole();
        $this->delete(route('departments.destroy',$empty))->assertRedirect()->assertSessionHasNoErrors();
        file_put_contents(__DIR__.'/TC-13-unreferenced.json',json_encode(['archived'=>$empty->fresh()?->archived_at !== null,'references'=>Course::where('department_id',$empty->id)->count()],JSON_PRETTY_PRINT));
        $this->assertNull($empty->fresh(),'Original deletion criterion for an unreferenced record.');
    }

    public function test_tc20_batch_issuance_returns_counts(): void
    {
        [$student,$schedule]=$this->studentWithSchedule();
        $admin=$this->admin();
        app(QrCredentialService::class)->issue($student,$admin);
        $ids=[$student->id,$schedule->instructor->user_id];
        $response=$this->postJson('/scanner-security/qr/batch',['user_ids'=>$ids]);
        file_put_contents(__DIR__.'/TC-20.json',json_encode(['synthetic_candidates'=>2,'issued_before'=>1,'http_status'=>$response->status(),'active_after'=>QrCredential::where('status','active')->count()],JSON_PRETTY_PRINT));
        $response->assertSuccessful()->assertJsonPath('issued',1)->assertJsonPath('skipped',1)->assertJsonPath('failed',0);
    }
}
