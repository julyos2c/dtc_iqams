<?php
use App\Models\{Role, User};
use App\Services\{QrAttendanceService,PersonnelAttendanceReportService,DailyPersonnelAttendanceExportService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\ScannerAttendanceFixtures;
use Tests\TestCase;

final class CapstoneEvidenceTest extends TestCase
{
    use RefreshDatabase, ScannerAttendanceFixtures;

    public function test_tc08_own_attendance_views_have_no_modification_controls(): void
    {
        foreach (['instructor'=>'instructor.attendance','staff'=>'staff.attendance.history'] as $role=>$page) {
            $user=$this->createPersonnel($role,'QA-'.strtoupper($role));
            $response=$this->actingAs($user)->get(route($page))->assertOk();
            $dom=new DOMDocument();
            $dom->loadHTML($response->getContent(), LIBXML_NOERROR|LIBXML_NOWARNING);
            $xpath=new DOMXPath($dom);
            $this->assertSame(0,$xpath->query("//form[contains(@action,'attendance-logs')] | //a[contains(@href,'attendance-logs')]")->length);
        }
    }

    public function test_tc10_department_export_excludes_other_personnel(): void
    {
        $person=$this->createPersonnel('instructor','QA-INSTRUCTOR');
        $this->createPersonnel('staff','QA-STAFF');
        $date=Carbon::parse('2026-08-10 08:00','Asia/Manila');
        app(QrAttendanceService::class)->record('QA-INSTRUCTOR','Lab',$date);
        $report=app(PersonnelAttendanceReportService::class)->getDailyReport($date,['personnel_type'=>'instructor','department_id'=>$person->instructor->department_id]);
        $this->assertSame([$person->id],$report['rows']->pluck('user_id')->all());
        $renderer=app(DailyPersonnelAttendanceExportService::class);
        foreach (['pdf','xlsx'] as $format) file_put_contents(__DIR__.'/TC-10-department.'.$format,$renderer->$format($report));
        $sheet=PhpOffice\PhpSpreadsheet\IOFactory::load(__DIR__.'/TC-10-department.xlsx')->getActiveSheet();
        $this->assertStringContainsString('Instructor',(string)$sheet->getCell('A7')->getValue());
        $this->assertSame('8:00 AM',(string)$sheet->getCell('B7')->getValue());
    }

    public function test_tc15_reset_notification_reaches_local_transport(): void
    {
        $user=User::factory()->create(['email'=>'capstone@example.test']);
        $this->post('/forgot-password',['email'=>$user->email])->assertRedirect()->assertSessionHasNoErrors();
        $messages=app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1,$messages);
        $message=$messages->first()->getOriginalMessage();
        $this->assertSame($user->email,$message->getTo()[0]->getAddress());
        $this->assertStringContainsString('reset-password',$message->getHtmlBody());
        $this->post('/forgot-password',['email'=>'unknown@example.test'])->assertRedirect();
        $this->assertCount(1,app('mailer')->getSymfonyTransport()->messages());
    }
}

