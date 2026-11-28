# HazFat ERP - Windows 10/11 installer (run as Administrator in the "docker" folder):
#   powershell -ExecutionPolicy Bypass -File .\install-windows.ps1
$ErrorActionPreference = 'Stop'
Set-Location -Path $PSScriptRoot

function New-Secret([int]$bytes) {
    $buf = New-Object byte[] $bytes
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($buf)
    return $buf
}

Write-Host "== HazFat ERP setup ==" -ForegroundColor Cyan

try { docker version --format '{{.Server.Version}}' | Out-Null }
catch {
    Write-Host "Docker Desktop is not running or not installed." -ForegroundColor Red
    Write-Host "Install it from https://www.docker.com/products/docker-desktop/ , start it, then run this script again."
    exit 1
}

$lanIp = (Get-NetIPAddress -AddressFamily IPv4 |
    Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' -and $_.PrefixOrigin -ne 'WellKnown' } |
    Select-Object -First 1).IPAddress
if (-not $lanIp) { $lanIp = 'localhost' }

if (-not (Test-Path '.env')) {
    $appKey = 'base64:' + [Convert]::ToBase64String((New-Secret 32))
    $rootPw = -join ((New-Secret 16) | ForEach-Object { $_.ToString('x2') })
    $dbPw = -join ((New-Secret 16) | ForEach-Object { $_.ToString('x2') })
    $content = (Get-Content '.env.example' -Raw) `
        -replace '(?m)^APP_KEY=.*$', "APP_KEY=$appKey" `
        -replace '(?m)^APP_URL=.*$', "APP_URL=http://$lanIp" `
        -replace '(?m)^DB_ROOT_PASSWORD=.*$', "DB_ROOT_PASSWORD=$rootPw" `
        -replace '(?m)^HAZFAT_DB_PASSWORD=.*$', "HAZFAT_DB_PASSWORD=$dbPw"
    [System.IO.File]::WriteAllText((Join-Path $PSScriptRoot '.env'), $content, (New-Object System.Text.UTF8Encoding $false))
    Write-Host "Created docker\.env with random passwords. Keep a copy of it in a safe place." -ForegroundColor Yellow
}

New-Item -ItemType Directory -Force -Path 'backups' | Out-Null
New-Item -ItemType Directory -Force -Path 'import' | Out-Null

Write-Host "Building and starting HazFat (first time can take several minutes)..."
docker compose up -d --build
if ($LASTEXITCODE -ne 0) { Write-Host "docker compose failed." -ForegroundColor Red; exit 1 }

$port = ((Get-Content '.env') | Where-Object { $_ -match '^HAZFAT_PORT=' }) -replace 'HAZFAT_PORT=', ''
if (-not $port) { $port = '80' }
if (-not (Get-NetFirewallRule -DisplayName 'HazFat ERP' -ErrorAction SilentlyContinue)) {
    New-NetFirewallRule -DisplayName 'HazFat ERP' -Direction Inbound -Protocol TCP -LocalPort $port -Action Allow -Profile Private,Domain | Out-Null
    Write-Host "Opened TCP port $port in Windows Firewall (private/domain networks)."
}

$url = if ($port -eq '80') { "http://$lanIp" } else { "http://${lanIp}:$port" }
Write-Host ""
Write-Host "HazFat ERP is running." -ForegroundColor Green
Write-Host "On this computer:        http://localhost$(if ($port -ne '80') { ":$port" })"
Write-Host "On other computers (LAN): $url"
Write-Host "Daily backups folder:     $PSScriptRoot\backups"
Write-Host "Reference-system import:  copy .mdf files to $PSScriptRoot\import"
Write-Host ""
Write-Host "First run: open the address above to create the system administrator and the first company."
Write-Host "Demo company for training: Settings > Companies > 'Create demo company', or run:"
Write-Host "  docker compose exec -u www-data app php artisan hazfat:demo"
