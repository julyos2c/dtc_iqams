<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Instructor;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstructorNameFieldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_an_instructor_with_conventionally_formatted_name_fields(): void
    {
        Storage::fake('public');
        $admin = $this->user('admin');
        Role::firstOrCreate(['role_name' => 'instructor']);
        $department = Department::create([
            'department_code' => 'TED',
            'department_name' => 'Teacher Education',
        ]);

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->post(route('instructors.store'), [
            'department_id' => $department->id,
            'employee_no' => 'INS-2026-001',
            'name_prefix' => 'Engr.',
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'professional_credentials' => 'LPT, MATVE',
            'email' => 'juan@example.test',
            'avatar' => UploadedFile::fake()->createWithContent(
                'juan.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='),
            ),
        ])->assertRedirect(route('instructors.index'));

        $instructor = Instructor::firstOrFail();
        $this->assertSame('active', $instructor->user->qrCredentials()->sole()->status);
        $this->assertSame('Engr. Juan Santos Dela Cruz, LPT, MATVE', $instructor->fullName());
        $this->assertSame($instructor->fullName(), $instructor->user->name);
        $this->assertDatabaseHas('instructors', [
            'name_prefix' => 'Engr.',
            'middle_name' => 'Santos',
            'professional_credentials' => 'LPT, MATVE',
        ]);
    }

    public function test_admin_can_update_instructor_name_fields_and_sync_the_user_name(): void
    {
        $admin = $this->user('admin');
        $instructorUser = $this->user('instructor');
        $department = Department::create([
            'department_code' => 'ENG',
            'department_name' => 'Engineering',
        ]);
        $instructor = Instructor::create([
            'user_id' => $instructorUser->id,
            'department_id' => $department->id,
            'employee_no' => 'INS-2026-002',
            'first_name' => 'Maria',
            'last_name' => 'Reyes',
            'qr_code' => 'INS-2026-002',
        ]);

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->put(route('instructors.update', $instructor), [
            'department_id' => $department->id,
            'name_prefix' => 'Dr.',
            'first_name' => 'Maria',
            'middle_name' => 'Lopez',
            'last_name' => 'Reyes',
            'professional_credentials' => 'LPT',
        ])->assertRedirect(route('instructors.index'));

        $this->assertSame('Dr. Maria Lopez Reyes, LPT', $instructor->fresh()->fullName());
        $this->assertSame('Dr. Maria Lopez Reyes, LPT', $instructorUser->fresh()->name);
    }

    public function test_excel_import_previews_confirms_and_flags_existing_accounts(): void
    {
        $this->actingAs($this->user('admin'));
        Role::firstOrCreate(['role_name' => 'instructor']);
        Department::create(['department_code' => 'IT', 'department_name' => 'Information Technology']);
        $path = tempnam(sys_get_temp_dir(), 'import');
        try {
            $template = $this->get(route('instructors.import.template'))->assertOk()->streamedContent();
            $this->post(route('instructors.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('empty.xlsx', $template),
            ])->assertRedirect(route('instructors.import'))->assertSessionHas('error', 'Add at least one instructor below the headings.');
            $this->get(route('instructors.import'))->assertOk()->assertSee('Add at least one instructor below the headings.');
            file_put_contents($path, $template);
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $book->getActiveSheet()->fromArray(['EMP-01', 'Jane', null, 'Santos', 'jane@example.test', 'IT'], null, 'A2');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
            $upload = fn () => UploadedFile::fake()->createWithContent('staff.xlsx', file_get_contents($path));
            $preview = $this->post(route('instructors.import.preview'), ['file' => $upload()])->assertOk()->assertSee('Confirm import');
            $preview->assertSeeText('1 of 1 ready')->assertDontSeeText('to correct')->assertDontSeeText('@if($invalid)');
            $this->assertDatabaseCount('instructors', 0);
            $this->post(route('instructors.import.confirm'), ['token' => $preview->viewData('token')])->assertRedirect(route('instructors.index'));
            $this->assertDatabaseHas('instructors', ['employee_no' => 'EMP-01']);
            $this->assertSame('active', Instructor::where('employee_no', 'EMP-01')->sole()->user->qrCredentials()->sole()->status);
            $this->post(route('instructors.import.preview'), ['file' => $upload()])->assertOk()->assertDontSee('Confirm import')
                ->assertSee('already been taken')->assertSeeText('0 of 1 ready')->assertSeeText('1 row to correct')->assertDontSeeText('@endif');
        } finally {
            unlink($path);
        }
    }

    private function user(string $role): User
    {
        return User::factory()->create([
            'role_id' => Role::firstOrCreate(['role_name' => $role])->id,
            'status' => 'active',
        ]);
    }
}
