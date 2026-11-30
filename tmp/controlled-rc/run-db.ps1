param([string]$Candidate)
$ErrorActionPreference='Stop'
Set-Location -LiteralPath $Candidate
while (!(Test-Path vendor/autoload.php)) {Start-Sleep 2}
$bin='C:\xampp\mysql\bin'
$env:APP_ENV='testing'
$env:APP_KEY='base64:'+ [Convert]::ToBase64String([Text.Encoding]::ASCII.GetBytes([guid]::NewGuid().ToString('N')))
$env:DB_CONNECTION='mysql'
$env:DB_HOST='127.0.0.1'
$env:DB_USERNAME='root'
$env:DB_PASSWORD=''
$env:DB_URL=''
$env:MAIL_MAILER='array'
$env:SESSION_DRIVER='array'
$env:CACHE_STORE='array'
$env:QUEUE_CONNECTION='sync'
$env:OPENSSL_CONF=Join-Path (Split-Path (Get-Command php).Source) 'extras/ssl/openssl.cnf'
foreach ($port in @(13317,13328,13329,13318)){
$trial=Join-Path $env:TEMP ('iqams-db-qual-'+[guid]::NewGuid().ToString('N'))
New-Item -Type Directory $trial | Out-Null
$data=Join-Path $trial 'data'
$env:APP_CONFIG_CACHE=Join-Path $trial 'unused.php'
$env:DB_PORT="$port"
$listener=[Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback,$port)
$listener.Start();$listener.Stop()
& "$bin/mysql_install_db.exe" "--datadir=$data" "--port=$port" > "$trial/init.log"
if($LASTEXITCODE){throw 'Init failed'}
$process=Start-Process "$bin/mysqld.exe" -ArgumentList @('--no-defaults',"--datadir=$data","--port=$port",'--bind-address=127.0.0.1',"--log-error=$trial/server.log") -WorkingDirectory $trial -PassThru -WindowStyle Hidden
try{
Start-Sleep 3
if($process.HasExited){throw 'Private server failed'}
$client=@('--no-defaults','--protocol=TCP','--host=127.0.0.1',"--port=$port",'--user=root','--batch','--skip-column-names')
$actual=& "$bin/mysql.exe" @client -e 'select @@datadir'
if($LASTEXITCODE -or [IO.Path]::GetFullPath($actual).TrimEnd('\') -ne $data){throw 'Database target mismatch'}
$cases=switch($port){13317{@('EnrollmentApprovalConcurrencyTest','PasswordSetupConcurrencyTest')}13328{'ScannerReceiptConcurrencyTest'}13329{'OperationalAttendanceRaceTest'}13318{'AuditDatabasePrivilegesTest'}}
foreach($case in $cases){
$env:DB_DATABASE=@{EnrollmentApprovalConcurrencyTest='iqams_enrollment_test';PasswordSetupConcurrencyTest='iqams_password_setup_test';ScannerReceiptConcurrencyTest='iqams_phase3_disposable';OperationalAttendanceRaceTest='iqams_phase4_verification';AuditDatabasePrivilegesTest='iqams_audit_privilege_test'}[$case]
& "$bin/mysql.exe" @client -e "create database $env:DB_DATABASE character set utf8mb4"
if($LASTEXITCODE){throw 'Private schema failed'}
php artisan migrate --force > "$trial/migrate.log"
if($LASTEXITCODE){throw 'Migration failed'}
if($port -eq 13318){
$env:IQAMS_AUDIT_PRIVILEGE_TEST='1'
$env:IQAMS_AUDIT_TEST_USER='audit_test'
$env:IQAMS_AUDIT_TEST_PASSWORD=[guid]::NewGuid().ToString('N')
"create user 'audit_test'@'localhost' identified by '$env:IQAMS_AUDIT_TEST_PASSWORD'; grant select,insert on iqams_audit_privilege_test.audit_logs to 'audit_test'@'localhost';" | & "$bin/mysql.exe" @client
if($LASTEXITCODE){throw 'Test grants failed'}
}
php vendor/phpunit/phpunit/phpunit --do-not-cache-result "tests/Integration/$case.php" > "qual-$case.txt"
Write-Output "$case exit=$LASTEXITCODE"
}
} finally {if(!$process.HasExited){Stop-Process -Id $process.Id}}
}
