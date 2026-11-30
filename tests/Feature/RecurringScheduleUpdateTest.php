<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\AttendanceLog;
use App\Models\Instructor;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecurringScheduleUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Instructor $instructor;
    private Instructor $otherInstructor;
    private Subject $subject;
    private Subject $otherSubject;
    private Section $section;
    private Section $otherSection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['role_id' => Role::findByName('admin')->id]);
        $department = Department::create(['department_code' => 'CCS', 'department_name' => 'Computing']);
        $course = Course::create(['department_id' => $department->id, 'course_code' => 'BSIT', 'course_name' => 'Information Technology']);
        $this->section = Section::create(['course_id' => $course->id, 'section_name' => 'A', 'school_year' => '2026-2027', 'semester' => '1st']);
        $this->otherSection = Section::create(['course_id' => $course->id, 'section_name' => 'B', 'school_year' => '2026-2027', 'semester' => '1st']);
        $this->subject = Subject::create(['subject_code' => 'IT101', 'subject_name' => 'Introduction to IT', 'units' => 3]);
        $this->otherSubject = Subject::create(['subject_code' => 'IT102', 'subject_name' => 'Programming', 'units' => 3]);
        $this->instructor = $this->instructor($department, 'INS-001');
        $this->otherInstructor = $this->instructor($department, 'INS-002');
    }

    public function test_schedule_import_previews_conflicts_and_groups_ready_days(): void
    {
        $this->group(['sunday'], ['start_time' => '23:00', 'end_time' => '01:00']);
        $this->actingAs($this->admin)->get(route('schedules.import'))->assertOk();
        $template = $this->get(route('schedules.import.template'))->assertDownload('schedule-import-template.xlsx');
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('schedule.xlsx', $template->streamedContent());
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getPathname());
        $this->assertSame('SubjectCodes', $book->getActiveSheet()->getCell('A101')->getDataValidation()->getFormula1());
        foreach (['B' => 'EmployeeNumbers', 'C' => 'ScheduleSections', 'G' => 'ScheduleRooms'] as $column => $range) {
            $this->assertSame($range, $book->getActiveSheet()->getCell($column.'101')->getDataValidation()->getFormula1());
        }
        $this->assertSame('INS-001', $book->getSheetByName('Instructors')->getCell('A2')->getValue());
        $this->assertSame('A', $book->getSheetByName('Sections')->getCell('A2')->getValue());
        $this->assertSame('Room 101', $book->getSheetByName('Rooms')->getCell('A2')->getValue());
        $this->assertFalse($book->getActiveSheet()->getCell('G2')->getDataValidation()->getShowErrorMessage());
        $this->assertSame('IT101', $book->getSheetByName('Subjects')->getCell('A2')->getValue());
        $this->assertSame($this->subject->subject_name, $book->getSheetByName('Subjects')->getCell('B2')->getValue());
        $days = $book->getActiveSheet()->getCell('D101')->getDataValidation();
        $this->assertSame('list', $days->getType());
        $this->assertSame('ScheduleDays', $days->getFormula1());
        $this->assertTrue($days->getShowDropDown());
        foreach (['E2', 'F101'] as $cell) {
            $hint = $book->getActiveSheet()->getCell($cell)->getDataValidation();
            $this->assertTrue($hint->getShowInputMessage());
            $this->assertStringContainsString('hour first', $hint->getPrompt());
        }
        $this->assertSame(127, $book->getSheetByName('Day options')->getHighestDataRow());
        $book->getActiveSheet()->fromArray([
            ['IT101', 'INS-001', 'A', 'Monday, Friday', '08:00', '09:00', 'Room 1'],
            ['IT102', 'INS-002', 'B', 'Friday', '08:30', '09:30', 'room 1'],
            ['IT101', 'INS-001', 'A', 'Monday', '12:30 AM', '1:00 AM', 'Room 2'],
            ['IT101', 'INS-001', 'A', 'Monday', 0.5, '2:05 PM', 'Room 1'],
        ], null, 'A2');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file->getPathname());
        $preview = $this->post(route('schedules.import.preview'), ['file' => $file])
            ->assertOk()->assertViewHas('count', 2)->assertSee('Room conflicts with workbook row 2')
            ->assertSee('Instructor conflicts with an existing schedule')->assertSee('12:00 PM')->assertSee('2:05 PM');
        $this->assertDatabaseCount('schedules', 1);
        $payload = ['token' => $preview->viewData('token')];
        $this->post(route('schedules.import.confirm'), $payload)->assertRedirect(route('schedules.index'));
        $this->assertDatabaseCount('schedules', 4);
        $this->assertDatabaseHas('schedules', ['room' => 'Room 1', 'start_time' => '12:00', 'end_time' => '14:05']);
        $this->assertSame(1, Schedule::where('room', 'Room 1')->where('start_time', '08:00')
            ->distinct()->count('recurring_schedule_group_id'));
        $this->post(route('schedules.import.confirm'), $payload)->assertSessionHasErrors('file');
    }

    public function test_mwf_edit_updates_every_member_and_preserves_days(): void
    {
        $group = $this->group(['monday', 'wednesday', 'friday']);
        $attendance = AttendanceLog::create([
            'user_id' => $this->admin->id,
            'schedule_id' => $group[1]->id,
            'attendance_type' => 'time_in',
            'scan_time' => '2026-08-26 08:00:00',
            'status' => 'present',
        ]);

        $this->update($group->first(), [
            'subject_id' => $this->otherSubject->id,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'room' => 'Room 202',
            'apply_to_recurring' => '1',
        ])->assertSessionHasNoErrors();

        $updated = Schedule::where('recurring_schedule_group_id', $group->first()->recurring_schedule_group_id)->get();
        $this->assertEqualsCanonicalizing(['monday', 'wednesday', 'friday'], $updated->pluck('day')->all());
        $this->assertTrue($updated->every(fn (Schedule $schedule) =>
            $schedule->subject_id === $this->otherSubject->id
            && substr($schedule->start_time, 0, 5) === '09:00'
            && substr($schedule->end_time, 0, 5) === '10:00'
            && $schedule->room === 'Room 202'
        ));
        $this->assertSame($group[1]->id, $attendance->fresh()->schedule_id);
    }

    public function test_multi_day_creation_assigns_one_group_without_duplicates(): void
    {
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->post(route('schedules.store'), [
            'subject_id' => $this->subject->id,
            'instructor_id' => $this->instructor->id,
            'section_id' => $this->section->id,
            'days' => ['monday', 'wednesday', 'friday'],
            'start_time' => '08:00',
            'end_time' => '09:00',
            'room' => 'Room 101',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $created = Schedule::all();
        $this->assertCount(3, $created);
        $this->assertCount(1, $created->pluck('recurring_schedule_group_id')->unique());
        $this->assertNotNull($created->first()->recurring_schedule_group_id);
        $this->assertEqualsCanonicalizing(['monday', 'wednesday', 'friday'], $created->pluck('day')->all());
    }

    public function test_tth_edit_updates_both_days(): void
    {
        $group = $this->group(['tuesday', 'thursday']);

        $this->update($group->first(), [
            'instructor_id' => $this->otherInstructor->id,
            'apply_to_recurring' => '1',
        ])->assertSessionHasNoErrors();

        $updated = Schedule::where('recurring_schedule_group_id', $group->first()->recurring_schedule_group_id)->get();
        $this->assertEqualsCanonicalizing(['tuesday', 'thursday'], $updated->pluck('day')->all());
        $this->assertTrue($updated->every(fn (Schedule $schedule) => $schedule->instructor_id === $this->otherInstructor->id));
    }

    public function test_single_day_edit_only_updates_that_schedule(): void
    {
        $single = $this->group(['monday'])->first();
        $originalGroupId = $single->recurring_schedule_group_id;

        $this->update($single, ['room' => 'Room 303'])->assertSessionHasNoErrors();

        $this->assertSame('Room 303', $single->fresh()->room);
        $this->assertSame($originalGroupId, $single->fresh()->recurring_schedule_group_id);
        $this->assertSame(1, Schedule::count());
    }

    public function test_disabling_recurring_update_changes_only_one_day_and_detaches_it(): void
    {
        $group = $this->group(['monday', 'wednesday', 'friday']);
        $originalGroupId = $group->first()->recurring_schedule_group_id;
        $student = \App\Models\Student::create([
            'user_id' => User::factory()->create()->id, 'student_no' => 'SPLIT-001',
            'first_name' => 'Enrolled', 'last_name' => 'Student', 'course_id' => $this->section->course_id,
            'section_id' => $this->section->id, 'enrollment_type' => 'irregular', 'status' => 'active',
        ]);
        $enrollment = $student->scheduleEnrollments()->create(['recurring_schedule_group_id' => $originalGroupId]);

        $this->update($group->first(), [
            'start_time' => '11:00',
            'end_time' => '12:00',
            'apply_to_recurring' => '0',
        ])->assertSessionHasNoErrors();

        $monday = $group->first()->fresh();
        $this->assertNotSame($originalGroupId, $monday->recurring_schedule_group_id);
        $this->assertDatabaseHas('student_schedule_enrollments', ['id' => $enrollment->id]);
        $this->assertDatabaseHas('student_schedule_enrollments', [
            'student_id' => $student->id, 'recurring_schedule_group_id' => $monday->recurring_schedule_group_id,
        ]);
        $this->assertSame('11:00', substr($monday->start_time, 0, 5));
        $this->assertCount(2, Schedule::where('recurring_schedule_group_id', $originalGroupId)->get());
        $this->assertTrue(Schedule::where('recurring_schedule_group_id', $originalGroupId)->get()
            ->every(fn (Schedule $schedule) => substr($schedule->start_time, 0, 5) === '08:00'));
    }

    public function test_same_subject_groups_with_other_sections_instructors_or_rooms_are_untouched(): void
    {
        $target = $this->group(['monday', 'wednesday', 'friday']);
        $otherSection = $this->group(['monday', 'wednesday', 'friday'], ['section_id' => $this->otherSection->id]);
        $otherInstructor = $this->group(['monday', 'wednesday', 'friday'], ['instructor_id' => $this->otherInstructor->id]);
        $otherRoom = $this->group(['monday', 'wednesday', 'friday'], ['room' => 'Room 999']);

        $this->update($target->first(), [
            'start_time' => '09:00',
            'end_time' => '10:00',
            'apply_to_recurring' => '1',
        ])->assertSessionHasNoErrors();

        foreach ([$otherSection, $otherInstructor, $otherRoom] as $unrelated) {
            $this->assertTrue($unrelated->map->fresh()->every(
                fn (Schedule $schedule) => substr($schedule->start_time, 0, 5) === '08:00'
            ));
        }
    }

    public function test_admin_ui_defaults_recurring_option_on_and_instructor_uses_group_id(): void
    {
        $first = $this->group(['monday', 'wednesday', 'friday']);
        $this->group(['tuesday', 'thursday']);

        $this->actingAs($this->admin)->get(route('schedules.index'))
            ->assertOk()
            ->assertSee('Apply changes to all')
            ->assertSee('recurring schedules')
            ->assertSee('Changes will apply to', false);

        $instructorUser = $this->instructor->user;
        $response = $this->actingAs($instructorUser)->get(route('instructor.schedule'));
        $response->assertOk()->assertViewHas('scheduleGroups', function ($groups) use ($first) {
            return $groups->count() === 2
                && $groups->contains(fn (array $group) => count($group['days']) === $first->count());
        });
    }

    public function test_instructor_schedule_excludes_archived_offerings(): void
    {
        $schedule = $this->group(['monday'])->first();
        $schedule->update(['archived_at' => now()]);
        $this->actingAs($this->instructor->user)->get(route('instructor.schedule'))
            ->assertOk()->assertViewHas('scheduleGroups', fn ($groups) => $groups->isEmpty());
    }

    private function update(Schedule $schedule, array $changes)
    {
        $payload = array_merge([
            'subject_id' => $schedule->subject_id,
            'instructor_id' => $schedule->instructor_id,
            'section_id' => $schedule->section_id,
            'days' => [$schedule->day],
            'start_time' => substr($schedule->start_time, 0, 5),
            'end_time' => substr($schedule->end_time, 0, 5),
            'room' => $schedule->room,
        ], $changes);

        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->put(route('schedules.update', $schedule), $payload)->assertRedirect();
    }

    private function group(array $days, array $overrides = [])
    {
        $groupId = (string) Str::uuid();
        $attributes = array_merge([
            'recurring_schedule_group_id' => $groupId,
            'subject_id' => $this->subject->id,
            'instructor_id' => $this->instructor->id,
            'section_id' => $this->section->id,
            'start_time' => '08:00',
            'end_time' => '09:00',
            'room' => 'Room 101',
        ], $overrides);

        return collect($days)->map(fn (string $day) => Schedule::create($attributes + ['day' => $day]));
    }

    private function instructor(Department $department, string $employeeNo): Instructor
    {
        $user = User::factory()->create(['role_id' => Role::findByName('instructor')->id]);

        return Instructor::create([
            'user_id' => $user->id,
            'department_id' => $department->id,
            'employee_no' => $employeeNo,
            'first_name' => 'Test',
            'last_name' => $employeeNo,
        ]);
    }
}
