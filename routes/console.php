<?php

use Illuminate\Foundation\Inspiring;
use App\Jobs\RecordQueueHeartbeat;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use App\Services\ScannerCoverage;

Artisan::command('scanner:invalidate-attendance-policy', function () {
    if (!\App\Services\ScannerDeployment::existingOperations()) return 1;
    DB::transaction(function () {
        $state = DB::table('scanner_history_state')->where('id',1);
        $state->increment('revision');
        DB::table('scanner_history_versions')->updateOrInsert(
            ['subject'=>'global'], ['revision'=>$state->value('revision')]
        );
    });
    return 0;
})->purpose('Record an attendance policy change before changing rules during a local operational trial');

Schedule::call(fn () => app(ScannerCoverage::class)->reconcile())->name('scanner:reconcile-coverage')
    ->everyMinute()->onOneServer()->withoutOverlapping(5);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('attendance:mark-student-absences')
    ->everyMinute()
    ->onOneServer()
    ->withoutOverlapping(5);

Schedule::command('attendance:mark-school-event-absences')
    ->everyMinute()
    ->onOneServer()
    ->withoutOverlapping(5);

Schedule::command('ops:scheduler-heartbeat')
    ->everyMinute()
    ->onOneServer()
    ->withoutOverlapping(2);

Schedule::job(new RecordQueueHeartbeat)
    ->everyMinute()
    ->onOneServer()
    ->withoutOverlapping(2);

Schedule::command('reports:prune-exports')
    ->daily()
    ->onOneServer()
    ->withoutOverlapping(15);
Artisan::command('scanner:suspend-capture {approval}', function (string $approval) {
    if (!\Illuminate\Support\Str::isUuid($approval)) return 1;
    DB::transaction(function () use ($approval) {
        DB::table('scanner_history_state')->where('id', 1)->lockForUpdate()->firstOrFail();
        $inserted = DB::table('scanner_capture_suspensions')->insertOrIgnore([
            'approval_id' => $approval, 'cutoff_ms' => now()->getTimestampMs(),
        ]);
        if ($inserted) app(\App\Services\AuditLogger::class)->record('scanner.capture_suspended', null, ['approval_id'=>$approval]);
    });
    return 0;
})->purpose('Permanently close a deployment approval to new captures and retain its recovery cutoff');
