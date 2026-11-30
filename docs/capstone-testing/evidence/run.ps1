# Run from the repository root using PowerShell. Logs for a new run go to a new folder.
$ErrorActionPreference = 'Stop'
$env:APP_ENV = 'testing'
$env:APP_CONFIG_CACHE = 'bootstrap/cache/config.testing.php'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:MAIL_MAILER = 'array'
[Environment]::SetEnvironmentVariable('DB_URL',$null)
if (Select-String -Path .env -Pattern '^\s*DB_URL\s*=\s*[^\s#]') { throw 'Review database URL before continuing.' }
$e = 'docs/capstone-testing/evidence'
$run = Join-Path $e ('run-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory -Path $run -ErrorAction Stop | Out-Null
php "$e/isolation.php" | Tee-Object "$run/isolation.txt"
if ($LASTEXITCODE) { throw 'Isolation check failed.' }
foreach ($name in 'CapstoneVerificationTest','CapstoneWorkflowTest','CapstoneManagementTest','CapstoneEvidenceTest') {
    php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result --colors=never --log-junit "$run/$name.xml" "$e/$name.php" > "$run/$name.txt"
    Write-Output "$name exit code $LASTEXITCODE"
}
php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result --colors=never --log-junit "$run/regression.xml" > "$run/regression.txt"
Write-Output "Configured regression exit code $LASTEXITCODE"
