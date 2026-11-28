# Stops the HazFat services before an upgrade replaces their files.
foreach ($name in @('HazFatWeb', 'HazFatDB')) {
    if (Get-Service $name -ErrorAction SilentlyContinue) { Stop-Service $name -Force -ErrorAction SilentlyContinue }
}
