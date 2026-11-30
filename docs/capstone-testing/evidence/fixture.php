<?php
require __DIR__.'/isolation.php';
use Illuminate\Support\Facades\Artisan;
use App\Models\{ScannerTerminal,Role,User};
use Tests\Support\ScannerAttendanceFixtures;

$dir = realpath($argv[1]);
if (!$dir || !str_starts_with(basename($dir),'iqams-capstone-') || file_exists("$dir/restored.sqlite")) throw new RuntimeException('Fresh test directory required');
Artisan::call('migrate',['--force'=>true]);
$fixtures = new class { use ScannerAttendanceFixtures { createPersonnel as public personnel; } };
for ($i=1;$i<=10;$i++) $fixtures->personnel('staff',sprintf('QA-SCAN-%02d',$i));
$admin=User::factory()->create(['role_id'=>Role::create(['role_name'=>'admin'])->id,'username'=>'qa-operator','password'=>Illuminate\Support\Facades\Hash::make(getenv('CAPSTONE_PASSWORD'))]);
ScannerTerminal::create(['name'=>'Capstone','location'=>'Isolated station']);
$db=$c->getPdo();
function inventory(PDO $db): array {
    $tables=$db->query("SELECT name,sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);
    $result=[];
    foreach ($tables as $name=>$sql) {
        $rows=$db->query('SELECT * FROM "'.str_replace('"','""',$name).'"')->fetchAll(PDO::FETCH_NUM);
        $encoded=array_map('serialize',$rows);
        sort($encoded,SORT_STRING);
        $result[$name]=[count($rows),hash('sha256',$sql.serialize($encoded))];
    }
    return $result;
}
$before=inventory($db);
$db->exec('VACUUM INTO '.$db->quote("$dir/backup.sqlite"));
if (!copy("$dir/backup.sqlite","$dir/restored.sqlite")) throw new RuntimeException('Restore failed');
$restored=new PDO("sqlite:$dir/restored.sqlite");
$after=inventory($restored);
$integrity=$restored->query('PRAGMA integrity_check')->fetchColumn();
$fk=$restored->query('PRAGMA foreign_key_check')->fetchAll();
if ($before!==$after || $integrity!=='ok' || $fk) throw new RuntimeException('Integrity mismatch');
file_put_contents(__DIR__.'/TC-14.json', json_encode(['time'=>now()->toIso8601String(),'driver'=>'SQLite','operation'=>'VACUUM INTO then restore to independent file','backup_sha256'=>hash_file('sha256',"$dir/backup.sqlite"),'restored_sha256'=>hash_file('sha256',"$dir/restored.sqlite"),'all_tables_equal'=>true,'tables'=>count($before),'rows'=>array_sum(array_column($before,0)),'integrity'=>$integrity,'foreign_key_errors'=>count($fk),'inventory'=>$after],JSON_PRETTY_PRINT));
