<?php
use App\Http\Controllers\AttendanceLogController;
use App\Models\{AttendanceLog, AttendanceScanAudit, AuditLog, Role, ScannerTerminal, User};
use App\Services\QrAttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\Support\ScannerAttendanceFixtures;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = $app['db']->connection();
if (!app()->environment('testing') || $db->getDriverName() !== 'mysql' || $db->getDatabaseName() !== 'iqams_corrective_race'
    || $db->getConfig('host') !== '127.0.0.1' || (string) $db->getConfig('port') !== '13317') {
    throw new RuntimeException('A dedicated loopback race database is required.');
}
if ($argv[1] === 'seed') {
    $fixtures = new class { use ScannerAttendanceFixtures { studentWithSchedule as public classroom; } };
    [$student, $schedule] = $fixtures->classroom();
    User::factory()->create(['username'=>'audit-operator', 'role_id'=>Role::create(['role_name'=>'admin'])->id]);
    app(QrAttendanceService::class)->record('STU-001', 'Initial', Carbon::parse('2026-08-10 08:05', 'Asia/Manila'));
} elseif ($argv[1] === 'edit') {
    $log = AttendanceLog::sole();
    $request = Request::create('/attendance-logs/'.$log->id, 'PATCH', [
        'user_id'=>$log->user_id, 'schedule_id'=>$log->schedule_id, 'attendance_type'=>'time_in',
        'scan_time'=>'2026-08-10 08:10', 'scanner_location'=>$argv[2],
    ]);
    $operator = User::where('username','audit-operator')->sole();
    $request->setUserResolver(fn () => $operator);
    touch($argv[3]);
    $deadline = microtime(true) + 20;
    while (!is_file($argv[4])) {
        if (microtime(true) > $deadline) throw new RuntimeException('Missing release signal');
        usleep(10000);
    }
    app()->call([app(AttendanceLogController::class), 'update'], ['request'=>$request,'attendanceLog'=>$log]);
} else {
    $events = AuditLog::where('action','attendance.corrected')->orderBy('id')->get();
    if ($events->count() !== 2) throw new RuntimeException('Expected two corrections');
    $first=$events[0]->metadata;
    $second=$events[1]->metadata;
    if ($first['before']['scanner_location'] !== 'Initial' || $first['after'] !== $second['before']
        || $second['after']['scanner_location'] !== AttendanceLog::sole()->scanner_location
        || $first['after']['scanner_location'] === $second['after']['scanner_location']) throw new RuntimeException('Broken predecessor chain');
    echo json_encode(['verified'=>true,'first'=>$first,'second'=>$second],JSON_PRETTY_PRINT);
}
