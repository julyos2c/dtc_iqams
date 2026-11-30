<?php

use App\Models\AuditLog;
use App\Models\QrCredential;
use App\Models\Role;
use App\Models\User;
use App\Services\QrCredentialService;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = $app['db']->connection();
if (!app()->environment('testing') || $db->getDriverName() !== 'mysql' || $db->getDatabaseName() !== 'iqams_qr_recovery_race'
    || $db->getConfig('host') !== '127.0.0.1' || (string) $db->getConfig('port') !== '13317') {
    throw new RuntimeException('Disposable QR recovery database required.');
}
if ($argv[1] === 'seed') {
    User::factory()->create(['username'=>'qa-race', 'role_id'=>Role::firstOrCreate(['role_name'=>'student'])->id]);
} elseif ($argv[1] === 'recover') {
    $user = User::where('username','qa-race')->sole();
    touch($argv[3]);
    $limit = microtime(true) + 20;
    while (!is_file($argv[4])) {
        if (microtime(true) > $limit) throw new RuntimeException('Release signal missing.');
        usleep(10000);
    }
    $card = app(QrCredentialService::class)->activeFor($user);
    file_put_contents($argv[3].'.id',(string)$card->id);
} else {
    $card = QrCredential::where('status','active')->sole();
    $ids = array_map(fn ($file) => (int)file_get_contents($file),array_slice($argv,2));
    if ($ids !== [$card->id,$card->id] || QrCredential::count() !== 1 || AuditLog::where('action','qr.issued')->count() !== 1) {
        throw new RuntimeException('Concurrent recoveries did not converge.');
    }
    echo json_encode(['workers'=>count($ids),'same_credential'=>true,'active_rows'=>1,'issuance_events'=>1], JSON_PRETTY_PRINT);
}
