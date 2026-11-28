# HazFat ERP - uninstall: removes the services, the scheduled task and the firewall rule.
# The data (data\mysql, app\storage, backups) is kept: delete the folder by hand only after copying the backups.
$ErrorActionPreference = 'Continue'
$root = Split-Path -Parent $PSScriptRoot

& schtasks /Delete /F /TN 'HazFat ERP Scheduler' 2>$null | Out-Null
foreach ($name in @('HazFatWeb', 'HazFatDB')) {
    if (Get-Service $name -ErrorAction SilentlyContinue) {
        Stop-Service $name -Force -ErrorAction SilentlyContinue
        & sc.exe delete $name | Out-Null
    }
}
Get-NetFirewallRule -DisplayName 'HazFat ERP' -ErrorAction SilentlyContinue | Remove-NetFirewallRule
foreach ($link in @('backups', 'import')) {
    $p = Join-Path $root $link
    if (Test-Path $p) { cmd /c rmdir "$p" | Out-Null }   # junction only, the target folder stays
}
