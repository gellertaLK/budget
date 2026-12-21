# Database backup: pg_dump inside the postgres container, written to backups/ on the host.
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '..')

New-Item -ItemType Directory -Path 'backups' -Force | Out-Null

$name = 'budget-{0}.sql' -f (Get-Date -Format 'yyyyMMdd-HHmmss')

docker compose exec -T postgres sh -c "pg_dump -U budget -d budget --clean --if-exists -f /backups/$name"
if ($LASTEXITCODE -ne 0) { throw "pg_dump failed (exit code $LASTEXITCODE)" }

$path = Join-Path 'backups' $name
if (-not (Test-Path $path)) { throw "A mentés nem jött létre: $path" }

Write-Host "Mentés kész: $path"
