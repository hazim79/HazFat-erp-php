# HazFat ERP - post-install setup (run elevated by the installer, safe to re-run).
#   - writes php.ini and the Apache config for this folder
#   - creates the database (MariaDB, MySQL-compatible) as a Windows service on first install
#   - creates docker-free .env, runs the migrations and caches
#   - registers the web server service, the backup/scheduler task and the firewall rule
# Re-running it (or installing a newer version over this one) keeps all data.
param([int]$Port = 0)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$php = Join-Path $root 'php\php.exe'
$app = Join-Path $root 'app'
$db = Join-Path $root 'mariadb'
$data = Join-Path $root 'data'
$dbData = Join-Path $data 'mysql'
$stateFile = Join-Path $data 'hazfat.json'
$conf = Join-Path $root 'installer-conf'

New-Item -ItemType Directory -Force -Path $data, (Join-Path $data 'tmp'), (Join-Path $root 'logs') | Out-Null
Start-Transcript -Path (Join-Path $root 'logs\setup.log') -Append | Out-Null
trap {
    Write-Host "SETUP FAILED: $_"
    Stop-Transcript | Out-Null
    exit 1
}

function Write-Utf8([string]$path, [string]$text) {
    [System.IO.File]::WriteAllText($path, $text, (New-Object System.Text.UTF8Encoding $false))
}
function New-Secret([int]$bytes) {
    $buf = New-Object byte[] $bytes
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($buf)
    return (-join ($buf | ForEach-Object { $_.ToString('x2') }))
}
function Test-PortFree([int]$p) {
    return -not (Get-NetTCPConnection -LocalPort $p -State Listen -ErrorAction SilentlyContinue)
}
function Invoke-Artisan([string[]]$arguments) {
    & $php (Join-Path $app 'artisan') @arguments
    if ($LASTEXITCODE -ne 0) { throw "artisan $($arguments -join ' ') failed ($LASTEXITCODE)" }
}
function Set-EnvValue([string]$text, [string]$key, [string]$value) {
    $line = "$key=$value"
    if ($text -match "(?m)^$key=.*$") { return [regex]::Replace($text, "(?m)^$key=.*$", [System.Text.RegularExpressions.MatchEvaluator] { param($m) $line }) }
    return $text.TrimEnd() + "`r`n$line`r`n"
}

# ---- saved state (ports, passwords, app key) survives upgrades and reinstalls ----
$state = @{}
if (Test-Path $stateFile) {
    (Get-Content $stateFile -Raw -Encoding UTF8 | ConvertFrom-Json).PSObject.Properties | ForEach-Object { $state[$_.Name] = $_.Value }
}
if (-not $state.web_port) {
    if ($Port -gt 0) { $state.web_port = $Port }
    else { $state.web_port = @(80, 8080, 8888, 8000) | Where-Object { Test-PortFree $_ } | Select-Object -First 1 }
    if (-not $state.web_port) { throw 'No free web port (80, 8080, 8888, 8000).' }
}
if (-not $state.db_port) {
    $state.db_port = @(3307, 3308, 3309, 3310) | Where-Object { Test-PortFree $_ } | Select-Object -First 1
    if (-not $state.db_port) { throw 'No free database port (3307-3310).' }
}
if (-not $state.db_root_password) { $state.db_root_password = New-Secret 16 }
if (-not $state.db_password) { $state.db_password = New-Secret 16 }
Write-Utf8 $stateFile ($state | ConvertTo-Json)
# the state file holds passwords: administrators and SYSTEM only
& icacls $stateFile /inheritance:r /grant:r '*S-1-5-32-544:F' '*S-1-5-18:F' | Out-Null

$rootFwd = $root -replace '\\', '/'
$webPort = [int]$state.web_port
$dbPort = [int]$state.db_port

# ---- PHP ----
Write-Host '== PHP'
$ini = (Get-Content (Join-Path $conf 'php.ini.tpl') -Raw -Encoding UTF8).Replace('{ROOT}', $root)
Write-Utf8 (Join-Path $root 'php\php.ini') $ini

# ---- database (MariaDB, MySQL compatible) ----
Write-Host '== Database'
$dbBin = Join-Path $db 'bin'
$client = @('mariadb.exe', 'mysql.exe') | ForEach-Object { Join-Path $dbBin $_ } | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not (Test-Path (Join-Path $dbData 'my.ini'))) {
    $installDb = @('mariadb-install-db.exe', 'mysql_install_db.exe') | ForEach-Object { Join-Path $dbBin $_ } | Where-Object { Test-Path $_ } | Select-Object -First 1
    & $installDb "--datadir=$dbData" '--service=HazFatDB' "--password=$($state.db_root_password)" "--port=$dbPort"
    if ($LASTEXITCODE -ne 0) { throw "Database initialisation failed ($LASTEXITCODE)" }
    $myIni = Get-Content (Join-Path $dbData 'my.ini') -Raw -Encoding UTF8
    $extra = Get-Content (Join-Path $conf 'my.ini.extra') -Raw -Encoding UTF8
    $myIni = $myIni -replace '(?m)^\[mysqld\]\s*$', ("[mysqld]`r`n" + $extra.Trim())
    Write-Utf8 (Join-Path $dbData 'my.ini') $myIni
}
if (-not (Get-Service HazFatDB -ErrorAction SilentlyContinue)) {
    $mysqld = @('mariadbd.exe', 'mysqld.exe') | ForEach-Object { Join-Path $dbBin $_ } | Where-Object { Test-Path $_ } | Select-Object -First 1
    & $mysqld --install HazFatDB "--defaults-file=$(Join-Path $dbData 'my.ini')"
}
Set-Service HazFatDB -StartupType Automatic
Start-Service HazFatDB
# native tools write warnings to stderr: in Windows PowerShell 5.1 a redirected stderr line would stop the script
$ErrorActionPreference = 'Continue'
for ($i = 0; $i -lt 60; $i++) {
    & $client -uroot "-p$($state.db_root_password)" -h 127.0.0.1 -P $dbPort -e 'SELECT 1' 2>$null | Out-Null
    if ($LASTEXITCODE -eq 0) { break }
    Start-Sleep -Seconds 1
}
$ErrorActionPreference = 'Stop'

# the application user: full rights on HazFatErp_* databases only (one database per company and year)
$sql = @'
CREATE USER IF NOT EXISTS 'hazfat'@'localhost' IDENTIFIED BY '{PW}';
CREATE USER IF NOT EXISTS 'hazfat'@'127.0.0.1' IDENTIFIED BY '{PW}';
ALTER USER 'hazfat'@'localhost' IDENTIFIED BY '{PW}';
ALTER USER 'hazfat'@'127.0.0.1' IDENTIFIED BY '{PW}';
GRANT ALL PRIVILEGES ON `HazFatErp\_%`.* TO 'hazfat'@'localhost';
GRANT ALL PRIVILEGES ON `HazFatErp\_%`.* TO 'hazfat'@'127.0.0.1';
CREATE DATABASE IF NOT EXISTS HazFatErp_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
FLUSH PRIVILEGES;
'@
$sqlFile = Join-Path $data 'tmp\hazfat-user.sql'
Write-Utf8 $sqlFile $sql.Replace('{PW}', [string]$state.db_password)
& $client -uroot "-p$($state.db_root_password)" -h 127.0.0.1 -P $dbPort -e "source $($sqlFile -replace '\\', '/')"
$code = $LASTEXITCODE
Remove-Item $sqlFile -Force
if ($code -ne 0) { throw "Creating the database user failed ($code)" }

# ---- application (.env, migrations, caches) ----
Write-Host '== Application'
# the real network card is the one with a default gateway (not a Hyper-V/WSL virtual adapter)
$lanIp = (Get-NetIPConfiguration -ErrorAction SilentlyContinue | Where-Object { $_.IPv4DefaultGateway -and $_.NetAdapter.Status -eq 'Up' } |
    Select-Object -First 1).IPv4Address.IPAddress
if (-not $lanIp) { $lanIp = (Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
    Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' -and $_.PrefixOrigin -ne 'WellKnown' } |
    Select-Object -First 1).IPAddress }
if (-not $lanIp) { $lanIp = 'localhost' }
$url = if ($webPort -eq 80) { "http://$lanIp" } else { "http://${lanIp}:$webPort" }

$envFile = Join-Path $app '.env'
$envText = if (Test-Path $envFile) { Get-Content $envFile -Raw -Encoding UTF8 } else { Get-Content (Join-Path $app '.env.example') -Raw -Encoding UTF8 }
$values = [ordered]@{
    APP_ENV = 'production'; APP_DEBUG = 'false'; APP_URL = $url
    DB_CONNECTION = 'mysql'; DB_HOST = '127.0.0.1'; DB_PORT = "$dbPort"; DB_DATABASE = 'HazFatErp_main'
    DB_USERNAME = 'hazfat'; DB_PASSWORD = [string]$state.db_password
    SESSION_DRIVER = 'file'; CACHE_STORE = 'file'; QUEUE_CONNECTION = 'sync'
    LOG_CHANNEL = 'daily'; LOG_LEVEL = 'warning'; MYSQL_BIN_DIR = $dbBin
}
foreach ($k in $values.Keys) { $envText = Set-EnvValue $envText $k $values[$k] }
if ($state.app_key) { $envText = Set-EnvValue $envText 'APP_KEY' ([string]$state.app_key) }
Write-Utf8 $envFile $envText
& icacls $envFile /inheritance:r /grant:r '*S-1-5-32-544:F' '*S-1-5-18:F' | Out-Null

foreach ($d in @('storage\app\backups', 'storage\app\import', 'storage\framework\cache\data', 'storage\framework\sessions', 'storage\framework\views', 'storage\logs', 'bootstrap\cache')) {
    New-Item -ItemType Directory -Force -Path (Join-Path $app $d) | Out-Null
}
Invoke-Artisan @('config:clear')
if (-not $state.app_key) {
    Invoke-Artisan @('key:generate', '--force')
    $state.app_key = ((Get-Content $envFile -Raw -Encoding UTF8) -split "`n" | Where-Object { $_ -like 'APP_KEY=*' } | Select-Object -First 1).Substring(8).Trim()
    Write-Utf8 $stateFile ($state | ConvertTo-Json)
}
Invoke-Artisan @('migrate', '--force')
Invoke-Artisan @('hazfat:migrate-companies')
Invoke-Artisan @('config:cache')
Invoke-Artisan @('route:cache')
Invoke-Artisan @('view:cache')

# short paths for the backups and the reference-system import folders
foreach ($pair in @(@('backups', 'storage\app\backups'), @('import', 'storage\app\import'))) {
    $link = Join-Path $root $pair[0]
    if (-not (Test-Path $link)) { cmd /c mklink /J "$link" "$(Join-Path $app $pair[1])" | Out-Null }
}

# ---- web server (Apache) ----
Write-Host '== Web server'
$httpdConf = Join-Path $root 'apache\conf\httpd.conf'
$conftext = (Get-Content (Join-Path $conf 'httpd.conf.tpl') -Raw -Encoding UTF8).Replace('{ROOT}', $rootFwd).Replace('{PORT}', "$webPort")
Write-Utf8 $httpdConf $conftext
$httpd = Join-Path $root 'apache\bin\httpd.exe'
& $httpd -t -f $httpdConf
if ($LASTEXITCODE -ne 0) { throw 'Apache configuration test failed' }
if (-not (Get-Service HazFatWeb -ErrorAction SilentlyContinue)) {
    & $httpd -k install -n HazFatWeb -f $httpdConf
}
Set-Service HazFatWeb -StartupType Automatic
Restart-Service HazFatWeb -Force -ErrorAction SilentlyContinue
Start-Service HazFatWeb

# ---- scheduler (nightly backups) ----
Write-Host '== Scheduler'
$artisan = Join-Path $app 'artisan'
& schtasks /Create /F /TN 'HazFat ERP Scheduler' /SC MINUTE /MO 1 /RU SYSTEM /TR "`"$php`" `"$artisan`" schedule:run" | Out-Null

# ---- firewall: the local network may open the system ----
if (-not (Get-NetFirewallRule -DisplayName 'HazFat ERP' -ErrorAction SilentlyContinue)) {
    New-NetFirewallRule -DisplayName 'HazFat ERP' -Direction Inbound -Protocol TCP -LocalPort $webPort -Action Allow -Profile Private, Domain | Out-Null
}

# ---- shortcut target ----
$local = if ($webPort -eq 80) { 'http://localhost' } else { "http://localhost:$webPort" }
Write-Utf8 (Join-Path $root 'HazFat ERP.url') "[InternetShortcut]`r`nURL=$local`r`n"

$check = $null
for ($i = 0; $i -lt 30; $i++) {
    try { $check = Invoke-WebRequest -Uri "$local/login" -UseBasicParsing -MaximumRedirection 5 -TimeoutSec 10; break } catch { Start-Sleep -Seconds 2 }
}
if (-not $check) { throw "The system did not answer on $local" }

Write-Host ''
Write-Host "HazFat ERP is running: $url  (on this computer: $local)"
Stop-Transcript | Out-Null
