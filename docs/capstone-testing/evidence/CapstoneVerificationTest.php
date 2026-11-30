<?php

use App\Models\Role;
use App\Models\ScannerTerminal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\ScannerAttendanceFixtures;
use Tests\TestCase;

final class CapstoneVerificationTest extends TestCase
{
    use RefreshDatabase, ScannerAttendanceFixtures;

    private function station(): void
    {
        $this->studentWithSchedule();
        $operator = $this->createUser(['role_id' => Role::create(['role_name' => 'admin'])->id]);
        $terminal = ScannerTerminal::create(['name' => 'QA', 'location' => 'Synthetic lab']);
        $this->actingAs($operator)->withSession(['scanner_terminal_id' => $terminal->id]);
    }

    private function scan(string $when)
    {
        $this->travelTo(Carbon::parse($when, 'Asia/Manila'));
        return $this->postJson(route('attendance-scanner.scan'), ['qr_code' => 'STU-001']);
    }

    public function test_tc02_threshold_change_applies_to_subsequent_scan(): void
    {
        $this->station();
        config(['attendance.present_grace_minutes' => 15]);
        $this->scan('2026-08-10 08:16')->assertCreated();
        $this->assertDatabaseHas('attendance_logs', ['status' => 'late']);
        config(['attendance.present_grace_minutes' => 20]);
        $this->scan('2026-08-17 08:16')->assertCreated();
        $this->assertDatabaseHas('attendance_logs', ['status' => 'present']);
    }

    public function test_tc03_rejected_scan_leaves_only_audit(): void
    {
        $this->station();
        $this->scan('2026-08-10 07:30')->assertUnprocessable()->assertJsonPath('code', 'rejected');
        $this->assertDatabaseCount('attendance_logs', 0);
        $this->assertDatabaseHas('attendance_scan_audits', ['outcome' => 'rejected']);
    }

    public function test_tc04_duplicate_after_one_second(): void
    {
        $this->station();
        $this->scan('2026-08-10 08:05:00')->assertCreated();
        $this->scan('2026-08-10 08:05:01')->assertOk()->assertJsonPath('code', 'already_recorded');
        $this->assertDatabaseCount('attendance_logs', 1);
    }
}
