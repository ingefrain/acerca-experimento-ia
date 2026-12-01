$ErrorActionPreference='Stop'
$root=Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
Set-Location -LiteralPath $root
php -r "require 'scripts/experiment/guard.php'; experimentRoot(getcwd());"
if ($LASTEXITCODE -ne 0) { throw 'Experiment guard rejected this checkout.' }
$env:APP_ENV='testing'
$env:APP_KEY='base64:'+ [Convert]::ToBase64String([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$env:ACERCA_OFFLINE_AUDIT='1'
php vendor/bin/phpunit --colors=never --filter 'PersistentProfiles|LocalAcceptance|Labor|Employee|PersonalPortal|FormsFoundation|FormSubmitCoverage|AccessAdministration|AuthorityProfiles|AdminNavigation|UnifiedLogin|ProfileMenu|OrganizationPrivacy|OfflineReview|NotificationsFoundation|WebPush|SaasIsolation|ClientSetupWizard'
if ($LASTEXITCODE -ne 0) { throw 'Regression checks did not pass.' }
