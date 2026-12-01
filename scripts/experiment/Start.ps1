$ErrorActionPreference='Stop'
$root=Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
Set-Location -LiteralPath $root
php scripts/experiment/init.php
if ($LASTEXITCODE -ne 0) { throw 'Initialization rejected; preserve and inspect the private directory.' }
Write-Host 'Local only: http://localhost:8894/evaluacion-local. Credentials: .experiment/ACCESOS_PRIVADOS.txt'
php -S 127.0.0.1:8894 -t public scripts/experiment/router.php
