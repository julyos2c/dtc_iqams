<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SubjectImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmation_imports_only_ready_subjects_once(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->actingAs(User::factory()->create(['role_id' => Role::findByName('admin', 'web')->id]));
        Subject::create(['subject_code' => 'OLD', 'subject_name' => 'Original', 'units' => 3]);

        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([
            ['subject_code', 'subject_name', 'units'],
            ['NEW', 'Lab', 0],
            ['OLD', 'Replacement', 5],
            ['NEW', 'Duplicate', 1],
            ['BAD', 'Invalid units', 11],
        ], null, 'A1', true);
        $file = UploadedFile::fake()->create('subjects.xlsx');
        (new Xlsx($book))->save($file->getPathname());
        $preview = $this->post(route('subjects.import.preview'), ['file' => $file])
            ->assertOk()->assertViewHas('count', 1)->assertSee('3 skipped');
        $this->assertDatabaseMissing('subjects', ['subject_code' => 'NEW']);

        $payload = ['token' => $preview->viewData('token')];
        $this->post(route('subjects.import.confirm'), $payload)->assertRedirect(route('subjects.index'));
        $this->assertDatabaseHas('subjects', ['subject_code' => 'NEW', 'units' => 0]);
        $this->assertDatabaseHas('subjects', ['subject_code' => 'OLD', 'subject_name' => 'Original']);
        $this->assertDatabaseMissing('subjects', ['subject_code' => 'BAD']);
        $this->post(route('subjects.import.confirm'), $payload)->assertSessionHasErrors('file');
    }
}
