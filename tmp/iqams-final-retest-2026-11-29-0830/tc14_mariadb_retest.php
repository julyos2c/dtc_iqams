<?php

$root = getcwd();
$run = __DIR__;
$mysql = 'C:/xampp/mysql/bin';
$port = 13317;
$database = 'iqams_enrollment_test';
$evidence = $root.'/docs/capstone-testing/reconciliation-2026-11-29/TC-14-retest-2026-11-29.json';
if (file_exists($evidence)) { throw new RuntimeException('Refusing to overwrite evidence: '.$evidence); }
foreach (['mysql_install_db.exe', 'mysqld.exe', 'mysql.exe', 'mysqldump.exe'] as $binary) {
    if (!is_file($mysql.'/'.$binary)) { throw new RuntimeException('Missing MariaDB tool '.$mysql.'/'.$binary); }
}
$probe = @stream_socket_server('tcp://127.0.0.1:'.$port, $errno, $error);
if (! $probe) { throw new RuntimeException('Loopback port '.$port.' is already in use: '.$error); }
fclose($probe);
$directory = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'iqams-tc14-retest-20261129-'.bin2hex(random_bytes(4));
$data = $directory.'/data';
if (!mkdir($directory, 0700, true)) { throw new RuntimeException('Could not create isolated MariaDB directory.'); }
$password = bin2hex(random_bytes(24));
$baseEnv = getenv();
$env = array_merge(is_array($baseEnv) ? $baseEnv : [], [
    'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_TIMEZONE' => 'Asia/Manila',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_CONFIG_CACHE' => $directory.'/unused-config.php',
    'OPENSSL_CONF' => 'C:/xampp/php/extras/ssl/openssl.cnf',
    'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string)$port,
    'DB_DATABASE' => $database, 'DB_USERNAME' => 'root', 'DB_PASSWORD' => $password,
    'DB_URL' => '', 'DB_SOCKET' => '', 'MYSQL_PWD' => $password,
    'MAIL_MAILER' => 'array', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
]);
function command(array $argv, array $env, string $cwd, ?string $stdin = null): array {
    $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($argv, $spec, $pipes, $cwd, $env, ['bypass_shell' => true]);
    if (!is_resource($proc)) { throw new RuntimeException('Could not start: '.implode(' ', $argv)); }
    if ($stdin !== null) { fwrite($pipes[0], $stdin); }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $code = proc_close($proc);
    if ($code !== 0) { throw new RuntimeException('Command exit '.$code.': '.implode(' ', $argv)."\n".$stdout.$stderr); }
    return [$stdout, $stderr];
}
$client = [$mysql.'/mysql.exe', '--no-defaults', '--protocol=tcp', '--host=127.0.0.1', '--port='.$port, '--user=root', '--batch', '--skip-column-names'];
$serverLog = $directory.'/server.log';
$server = null;
$logHandle = fopen($serverLog, 'ab');
try {
    command([$mysql.'/mysql_install_db.exe', '--datadir='.$data, '--password='.$password, '--port='.$port, '--silent'], $env, $root);
    $server = proc_open([$mysql.'/mysqld.exe', '--no-defaults', '--basedir='.$mysql.'/..', '--datadir='.$data, '--bind-address=127.0.0.1', '--port='.$port, '--console'], [0 => ['file', 'NUL', 'r'], 1 => $logHandle, 2 => $logHandle], $pipes, $root, $env, ['bypass_shell' => true]);
    if (!is_resource($server)) { throw new RuntimeException('Could not start the isolated MariaDB server.'); }
    $pdo = null;
    for ($attempt=0; $attempt<90; $attempt++) {
        $status = proc_get_status($server);
        if (!$status['running']) { throw new RuntimeException('Isolated MariaDB exited during startup. See '.$serverLog); }
        try {
            $pdo = new PDO('mysql:host=127.0.0.1;port='.$port.';dbname=mysql;charset=utf8mb4', 'root', $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $actual = realpath(rtrim((string)$pdo->query('SELECT @@datadir')->fetchColumn(), '/\\'));
            if ($actual !== realpath($data)) { throw new RuntimeException('MariaDB data-directory verification failed: '.$actual); }
            break;
        } catch (PDOException $error) { usleep(250000); }
    }
    if (!$pdo) { throw new RuntimeException('Isolated MariaDB did not accept connections. See '.$serverLog); }
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $xml = $run.'/EnrollmentApprovalConcurrencyTest.xml';
    $testLog = $run.'/EnrollmentApprovalConcurrencyTest.txt';
    [$testOutput, $testError] = command(['php', '-d', 'memory_limit=2G', 'vendor/bin/phpunit', '--do-not-cache-result', '--colors=never', '--log-junit', $xml, 'tests/Integration/EnrollmentApprovalConcurrencyTest.php'], $env, $root);
    file_put_contents($testLog, $testOutput.$testError);
    $dumpCommand = [$mysql.'/mysqldump.exe', '--no-defaults', '--protocol=tcp', '--host=127.0.0.1', '--port='.$port, '--user=root', '--single-transaction', '--skip-comments', '--skip-dump-date', '--order-by-primary', '--hex-blob', '--skip-extended-insert'];
    [$backup] = command(array_merge($dumpCommand, [$database]), $env, $root);
    file_put_contents($directory.'/source.sql', $backup);
    $destination = 'iqams_capstone_restore';
    $pdo->exec('CREATE DATABASE `'.$destination.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    command(array_merge($client, [$destination]), $env, $root, $backup);
    [$restored] = command(array_merge($dumpCommand, [$destination]), $env, $root);
    file_put_contents($directory.'/restored.sql', $restored);
    $dest = new PDO('mysql:host=127.0.0.1;port='.$port.';dbname='.$destination.';charset=utf8mb4', 'root', $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $tables = $dest->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $counts = [];
    foreach ($tables as $table) { $quoted = '`'.str_replace('`', '``', $table).'`'; $counts[$table] = (int)$dest->query('SELECT COUNT(*) FROM '.$quoted)->fetchColumn(); }
    $same = hash('sha256', $backup) === hash('sha256', $restored) && $backup === $restored;
    $record = [
        'evidence_type' => 'NEW TC-14 retest evidence; not recovery of overwritten historical evidence',
        'executed_at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
        'server' => $dest->query('SELECT VERSION()')->fetchColumn(),
        'scope' => 'new loopback MariaDB data directory; synthetic data; deterministic dump, restore to separate schema, re-export and compare',
        'verified_data_directory' => realpath($data), 'source_schema' => $database, 'restored_schema' => $destination,
        'tables' => count($tables), 'rows' => array_sum($counts), 'row_counts' => $counts,
        'backup_sha256' => hash('sha256', $backup), 'restored_dump_sha256' => hash('sha256', $restored),
        'backup_dump_bytes' => strlen($backup), 'restored_dump_bytes' => strlen($restored), 'byte_identical' => $same,
        'synthetic_setup_test' => 'EnrollmentApprovalConcurrencyTest.php', 'isolated_temp_directory' => $directory,
    ];
    if (!$same) { throw new RuntimeException('Restored deterministic dump differs from source dump.'); }
    file_put_contents($evidence, json_encode($record, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo json_encode(array_diff_key($record, ['row_counts' => true]), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        for ($i=0; $i<80; $i++) { $state = proc_get_status($server); if (!$state['running']) break; usleep(250000); }
        $state = proc_get_status($server);
        if ($state['running']) { proc_terminate($server, 9); }
        proc_close($server);
    }
    if (is_resource($logHandle)) { fclose($logHandle); }
}