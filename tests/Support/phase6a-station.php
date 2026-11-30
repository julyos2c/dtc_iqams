<?php

use App\Models\Role;
use App\Models\QrCredential;
use App\Models\ScannerTerminal;
use App\Models\User;
use App\Services\QrCredentialService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = realpath(config('database.connections.sqlite.database'));
$root = $db ? dirname($db) : '';
if (!$db || dirname($root) !== realpath(sys_get_temp_dir()) || !in_array(basename($root), ['iqams-phase6a-station','iqams-phase6a-capacity'], true) || basename($db) !== 'station.sqlite'
    || !$app->environment('local') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.url')
    || realpath(storage_path()) !== realpath($root.'/storage')) {
    exit(2);
}
if (($argv[1] ?? null) === 'expire' && basename($root) === 'iqams-phase6a-capacity') {
    DB::table('sessions')->where('user_id', User::where('username','station-operator')->sole()->id)
        ->update(['last_activity'=>now()->subMinutes(config('session.lifetime') + 1)->timestamp]);
    exit;
}
if (($argv[1] ?? null) === 'card' && basename($root) === 'iqams-phase6a-station') {
    $student = \App\Models\Student::where('student_no','STU-001')->sole();
    echo app(QrCredentialService::class)->plainText($student->user->qrCredentials()->where('status','active')->sole());
    exit;
}
if (($argv[1] ?? null) === 'inspect') {
    $counts = fn ($table, $column) => DB::table($table)->groupBy($column)->selectRaw("$column, count(*) as total")->pluck('total', $column);
    $logFiles = glob(storage_path('logs/*.log'));
    $evidence = implode("\n", array_map('file_get_contents', $logFiles))."\n".DB::table('audit_logs')->pluck('metadata')->implode("\n");
    $matches = 0;
    foreach (QrCredential::cursor() as $credential) {
        $card = app(QrCredentialService::class)->plainText($credential);
        if ($card && str_contains($evidence, $card)) $matches++;
    }
    echo json_encode(['migrations'=>DB::table('migrations')->count(), 'receipts'=>$counts('scanner_attendance_receipts','status'),
        'attendance'=>$counts('attendance_logs','status'), 'coverage'=>$counts('scanner_absence_obligations','state'),
        'conflicts'=>DB::table('scanner_receipt_conflicts')->count(), 'application_log_files'=>count($logFiles),
        'raw_issued_cards_found_in_logs_or_audit_metadata'=>$matches], JSON_PRETTY_PRINT);
    exit;
}
if (($argv[1] ?? null) !== 'seed' || filesize($db) !== 0) exit(3);
if (Artisan::call('migrate', ['--force'=>true]) !== 0) exit(4);
$admin = User::factory()->create(['role_id'=>Role::firstOrCreate(['role_name'=>'admin'])->id,'username'=>'station-operator',
    'password'=>trim(stream_get_contents(STDIN)),'must_change_password'=>false]);
ScannerTerminal::create(['name'=>'Phase 6A T-D4','location'=>'Disposable station']);
$cards = (new class {
    use \Tests\Support\ScannerAttendanceFixtures;

    public function cards(User $admin): array
    {
        [$first,$schedule] = $this->studentWithSchedule();
        $schedule->update(['start_time'=>'00:00','end_time'=>'23:59:59']);
        foreach (['tuesday','wednesday','thursday','friday','saturday','sunday'] as $day) {
            $schedule->replicate()->fill(['day'=>$day])->save();
        }
        $credentials = app(QrCredentialService::class);
        $cards = [];
        for ($i=1; $i<=101; $i++) {
            $label = sprintf('Student %03d',$i);
            $user = $first;
            if ($i > 1) {
                $user = $this->createUser(['role_id'=>$first->role_id,'status'=>'active']);
                $profile = $first->student->replicate();
                $profile->fill(['user_id'=>$user->id,'student_no'=>"LAB-$i",'qr_code'=>null,'first_name'=>'Synthetic','last_name'=>$label])->save();
            }
            $cards[$label] = $credentials->plainText($credentials->issue($user,$admin));
        }
        $credentials->revoke($user,$admin,'Other');
        $cards['Revoked'] = array_pop($cards);
        foreach (['staff','instructor'] as $role) {
            $person = $this->createPersonnel($role, "LAB-$role");
            $cards[ucfirst($role)] = $credentials->plainText($credentials->issue($person,$admin));
        }
        $cards['Unassigned'] = 'LAB-'.bin2hex(random_bytes(16));
        return $cards;
    }
})->cards($admin);
// Parent process renders these exclusively in the private disposable card sheet.
echo json_encode($cards, JSON_THROW_ON_ERROR);
