# Database restore from backups/<file>.sql. Overwrites the current database.
param(
    [Parameter(Mandatory = $true)]
    [string]$File,
    [switch]$Force
)
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '..')

$name = Split-Path -Leaf $File
if (-not (Test-Path -LiteralPath (Join-Path 'backups' $name))) {
    throw "Nincs ilyen fájl a backups mappában: $name"
}

if (-not $Force) {
    $answer = Read-Host 'Ez felülírja a jelenlegi adatbázist. Folytatod? (i/n)'
    if ($answer -ne 'i' -and $answer -ne 'I') {
        Write-Host 'Megszakítva.'
        exit 1
    }
}

docker compose exec -T postgres psql -U budget -d budget -v ON_ERROR_STOP=1 -f "/backups/$name"
if ($LASTEXITCODE -ne 0) { throw "psql failed (exit code $LASTEXITCODE)" }

Write-Host "Visszaállítva: $name"
