<?php

namespace Tests\Feature;

use App\Models\SchoolEvent;
use App\Services\SchoolEventAttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class FocusedTc17CancellationTest extends TestCase
{
    use RefreshDatabase;

    public function test_cancelled_event_is_excluded_from_attendance_finalization(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-11 10:00:00', 'Asia/Manila'));
        $event = SchoolEvent::create([
            'title' => 'Synthetic cancelled event', 'status' => 'cancelled', 'target_scope' => 'school',
            'attendance_mode' => 'event_attendance', 'starts_at' => '2026-08-10 08:00:00', 'ends_at' => '2026-08-10 09:00:00',
        ]);
        $processed = app(SchoolEventAttendanceService::class)->markDue();
        $this->assertSame(0, $processed);
        $this->assertSame('cancelled', $event->fresh()->status);
        $this->assertNull($event->fresh()->attendance_finalized_at);
        $this->assertDatabaseMissing('attendance_logs', ['school_event_id' => $event->id]);
    }
}