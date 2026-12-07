param(
    [string]$MySqlUser = 'root',
    [string]$Database = 'eksathe_bangladesh',
    [string]$MySql = 'C:\xampp\mysql\bin\mysql.exe',
    [string]$LoginPath = '',
    [switch]$IncludeDemoSeed
)

$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
if ($Database -notmatch '^[A-Za-z0-9_]+$') {
    throw 'Database name may contain only ASCII letters, numbers, and underscores.'
}
$commonArgs = @('--default-character-set=utf8mb4', '-u', $MySqlUser)
if ($LoginPath -ne '') {
    $commonArgs += "--login-path=$LoginPath"
}

& $MySql @commonArgs -e "CREATE DATABASE IF NOT EXISTS ``$Database`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
if ($LASTEXITCODE -ne 0) { throw "Could not create or select database: $Database" }

& $MySql @commonArgs $Database -e 'source schema.sql'
if ($LASTEXITCODE -ne 0) { throw 'schema.sql import failed' }

$files = @(
    'marketplace/database-marketplace.sql',
    'marketplace/upgrade-wholesale-visibility.sql',
    'migrations/001_cart_wishlist.sql',
    'migrations/002_orders_checkout.sql',
    'migrations/003_wholesale_rfq_pricing.sql',
    'migrations/004_reviews_messaging_notifications.sql',
    'migrations/005_admin_coupons_categories.sql',
    'migrations/006_audit_log_compat.sql',
    'migrations/007_inquiry_rate_limit_index.sql',
    'migrations/008_demo_seed_tracking.sql',
    'migrations/009_utf8mb4_charset.sql',
    'migrations/010_auth_and_payment_safety.sql',
    'migrations/011_marketplace_query_indexes.sql'
)

foreach ($file in $files) {
    & $MySql @commonArgs $Database -e "source $file"
    if ($LASTEXITCODE -ne 0) { throw "Import failed: $file" }
}

if ($IncludeDemoSeed -or $env:APP_ALLOW_DEMO_SEED -eq '1') {
    & $MySql @commonArgs $Database -e 'source seed/seed_demo.sql'
    if ($LASTEXITCODE -ne 0) { throw 'seed/seed_demo.sql import failed' }
}

Write-Host 'Database SQL import completed.'
