param([Parameter(Mandatory=$true)][ValidatePattern('^[a-f0-9]{64}$')][string]$ManifestSha256)
$ErrorActionPreference='Stop'
$root=Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
Set-Location -LiteralPath $root
python -X utf8 scripts/experiment/checkpoint.py --seal $ManifestSha256 --publish
if ($LASTEXITCODE -ne 0) { throw 'Stopped safely; preserve index and files. Re-run this command after resolving the reported cause.' }
