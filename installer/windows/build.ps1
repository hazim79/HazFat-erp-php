# HazFat ERP - assembles everything the Windows installer ships into build\stage:
#   php (8.3, thread safe for Apache), apache (Apache Lounge 2.4), mariadb (11.4 LTS, MySQL compatible),
#   app (this repository with its composer vendor folder), scripts and config templates.
# Run on Windows after "composer install --no-dev --optimize-autoloader" in the repository root:
#   pwsh installer\windows\build.ps1
# then compile installer\windows\hazfat.iss with Inno Setup 6 (ISCC.exe).
param([string]$Out = (Join-Path $PSScriptRoot 'build'))

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$repo = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$stage = Join-Path $Out 'stage'
$downloads = Join-Path $Out 'downloads'
$ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) HazFatInstallerBuild'

if (Test-Path $stage) { Remove-Item $stage -Recurse -Force }
New-Item -ItemType Directory -Force -Path $stage, $downloads | Out-Null
if (-not (Test-Path (Join-Path $repo 'vendor\autoload.php'))) { throw 'Run composer install --no-dev first.' }

function Get-File([string]$url, [string]$name) {
    $file = Join-Path $downloads $name
    if (-not (Test-Path $file)) {
        Write-Host "Downloading $url"
        Invoke-WebRequest -Uri $url -OutFile $file -UserAgent $ua -UseBasicParsing
    }
    return $file
}
function Expand-Single([string]$zip, [string]$target) {
    # extracts a zip whose content sits in one top folder, and moves that folder's content to $target
    $tmp = Join-Path $Out ('x' + [guid]::NewGuid().ToString('N').Substring(0, 8))
    Expand-Archive -Path $zip -DestinationPath $tmp -Force
    # the single top folder (Apache Lounge zips also carry readme files beside Apache24)
    $dirs = @(Get-ChildItem $tmp -Directory)
    $src = if ($dirs.Count -eq 1) { $dirs[0].FullName } else { $tmp }
    New-Item -ItemType Directory -Force -Path $target | Out-Null
    Get-ChildItem $src -Force | Move-Item -Destination $target -Force
    Remove-Item $tmp -Recurse -Force
}

# ---- PHP 8.3, thread safe x64 (Apache module) ----
$phpIndex = Invoke-RestMethod -Uri 'https://downloads.php.net/~windows/releases/releases.json' -UserAgent $ua
$php = $phpIndex.'8.3'
$phpZip = $php.'ts-vs16-x64'.zip.path
Write-Host "PHP $($php.version)"
Expand-Archive -Path (Get-File "https://downloads.php.net/~windows/releases/$phpZip" $phpZip) -DestinationPath (Join-Path $stage 'php') -Force
if (-not (Test-Path (Join-Path $stage 'php\php8apache2_4.dll'))) { throw 'php8apache2_4.dll missing: not a thread safe PHP build' }

# ---- Apache 2.4 (Apache Lounge, x64) ----
$page = (Invoke-WebRequest -Uri 'https://www.apachelounge.com/download/' -UserAgent $ua -UseBasicParsing).Content
$match = [regex]::Match($page, 'href="(/download/VS\d+/binaries/httpd-2\.4\.\d+-\d+-[Ww]in64-VS\d+\.zip)"')
if (-not $match.Success) { throw 'Apache Lounge download link not found' }
$apacheUrl = 'https://www.apachelounge.com' + $match.Groups[1].Value
Write-Host "Apache $apacheUrl"
Expand-Single (Get-File $apacheUrl (Split-Path $apacheUrl -Leaf)) (Join-Path $stage 'apache')
foreach ($extra in @('manual', 'htdocs', 'cgi-bin', 'include', 'lib')) {
    $p = Join-Path $stage "apache\$extra"
    if (Test-Path $p) { Remove-Item $p -Recurse -Force }
}

# ---- MariaDB 11.4 LTS (MySQL compatible), x64 zip ----
$maria = Invoke-RestMethod -Uri 'https://downloads.mariadb.org/rest-api/mariadb/11.4/' -UserAgent $ua
$version = ($maria.releases.PSObject.Properties.Name | Sort-Object { [version]$_ } | Select-Object -Last 1)
$mariaZip = "mariadb-$version-winx64.zip"
Write-Host "MariaDB $version"
Expand-Single (Get-File "https://archive.mariadb.org/mariadb-$version/winx64-packages/$mariaZip" $mariaZip) (Join-Path $stage 'mariadb')
Get-ChildItem (Join-Path $stage 'mariadb') -Recurse -Include *.pdb | Remove-Item -Force
foreach ($extra in @('include', 'mysql-test', 'sql-bench', 'data')) {
    $p = Join-Path $stage "mariadb\$extra"
    if (Test-Path $p) { Remove-Item $p -Recurse -Force }
}

# ---- Visual C++ runtime (needed by PHP, Apache and MariaDB) ----
Copy-Item (Get-File 'https://aka.ms/vs/18/release/vc_redist.x64.exe' 'vc_redist.x64.exe') (Join-Path $Out 'vc_redist.x64.exe') -Force

# ---- the application ----
$appDir = Join-Path $stage 'app'
& robocopy $repo $appDir /E /NFL /NDL /NJH /NJS /NP `
    /XD (Join-Path $repo '.git') (Join-Path $repo '.github') (Join-Path $repo 'installer') (Join-Path $repo 'tests') `
        (Join-Path $repo 'node_modules') (Join-Path $repo 'docs') (Join-Path $repo 'storage') `
    /XF .env .env.backup .phpunit.result.cache phpunit.xml | Out-Null
if ($LASTEXITCODE -ge 8) { throw "robocopy failed ($LASTEXITCODE)" }
# the user guide is shown inside the system (F1)
New-Item -ItemType Directory -Force -Path (Join-Path $appDir 'docs') | Out-Null
Copy-Item (Join-Path $repo 'docs\04-user-guide.md') (Join-Path $appDir 'docs\') -Force
# empty storage skeleton (logs, cache, sessions, backups...) without any local data
foreach ($d in @('app\backups', 'app\import', 'app\public', 'framework\cache\data', 'framework\sessions', 'framework\views', 'logs')) {
    New-Item -ItemType Directory -Force -Path (Join-Path $appDir "storage\$d") | Out-Null
}
Get-ChildItem (Join-Path $appDir 'bootstrap\cache') -Filter *.php -ErrorAction SilentlyContinue | Remove-Item -Force

# ---- scripts and config templates ----
Copy-Item (Join-Path $PSScriptRoot 'scripts') (Join-Path $stage 'scripts') -Recurse -Force
Copy-Item (Join-Path $PSScriptRoot 'conf') (Join-Path $stage 'installer-conf') -Recurse -Force

$versions = "PHP $($php.version)`r`nApache $(Split-Path $apacheUrl -Leaf)`r`nMariaDB $version`r`n"
[System.IO.File]::WriteAllText((Join-Path $stage 'COMPONENTS.txt'), $versions)
Write-Host $versions
Write-Host "Stage ready: $stage"
# robocopy leaves exit code 1 on success: end cleanly
exit 0
