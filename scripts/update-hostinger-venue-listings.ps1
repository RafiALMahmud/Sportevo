param([switch]$Resume)
$ErrorActionPreference = 'Stop'
$workspacePath = Split-Path -Parent $PSScriptRoot
$backendPath = Join-Path $workspacePath 'backend'
$packagePath = Join-Path $backendPath 'storage/app/private/hostinger-deploy'
$archive = Join-Path $packagePath 'venue-listings-release.tar.gz'
$statePath = Join-Path $packagePath 'venue-listings-release-state.json'
$logPath = Join-Path $backendPath 'storage/logs/hostinger-venue-listings.log'
$files = @(
    'app/Http/Controllers/Api/AdminController.php',
    'app/Http/Controllers/Api/TurfController.php',
    'app/Http/Controllers/Api/WorkflowController.php',
    'app/Http/Controllers/PublicPageController.php',
    'app/Models/Concerns/HasEncryptedEmail.php',
    'app/Models/Turf.php',
    'app/Observers/AccountNotificationObserver.php',
    'routes/api.php',
    'routes/console.php',
    'database/migrations/2026_12_06_000002_allow_listing_only_complexes.php',
    'database/data/venue-listings.csv'
)
$remote = 'u302655234@147.93.78.83'
New-Item -ItemType Directory -Force $packagePath | Out-Null
if ($Resume) {
    $name = (Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json).stage
    if ($name -notmatch '^\.sportevo-release-[a-f0-9]{32}$') { throw 'Invalid release state.' }
} else {
    foreach ($file in ($files | Where-Object { $_ -like '*.php' })) {
        & php -l (Join-Path $backendPath $file)
        if ($LASTEXITCODE -ne 0) { throw "PHP validation failed: $file" }
    }
    & tar.exe -czf $archive -C $backendPath @files public/build
    if ($LASTEXITCODE -ne 0) { throw 'Release archive failed.' }
    $name = '.sportevo-release-' + [Guid]::NewGuid().ToString('N')
    @{ stage = $name } | ConvertTo-Json | Set-Content -LiteralPath $statePath -Encoding UTF8
}
Write-Host 'Deploying listing-only venues (138 imported) and admin listing tools.'
Write-Host 'The turfs tables are backed up first. Data, photos, credentials and keys are preserved.'
$failed = $false
try {
    if (-not $Resume) {
        & scp -P 65002 $archive "${remote}:$name.tar.gz"
        if ($LASTEXITCODE -ne 0) { throw 'Upload failed; the hosted site was not activated.' }
    }
    $command = @'
set -eu
umask 077
name=STAGE_NAME
stage="$HOME/$name"
app="$HOME/domains/sportevo.games/sportevo"
public="$HOME/domains/sportevo.games/public_html"
files='FILE_LIST'
test -f "$app/artisan"
test -f "$public/index.php"
mkdir -p "$stage"
chmod 700 "$stage"
if ! test -f "$stage/previous-code.tar.gz"; then
  tar -czf "$stage/previous-code.tar.gz" -C "$app" app routes database/migrations bootstrap/cache
  tar -czf "$stage/previous-build.tar.gz" -C "$public" build
  # Back up the table the migration changes; credentials go through the environment, not argv.
  cd "$app"
  eval "$(php -r 'require "vendor/autoload.php"; $e=Dotenv\Dotenv::parse(file_get_contents(".env")); foreach(["DB_HOST","DB_PORT","DB_DATABASE","DB_USERNAME","DB_PASSWORD"] as $k) echo "export ",$k,"=",escapeshellarg($e[$k]??""),PHP_EOL;')"
  MYSQL_PWD="$DB_PASSWORD" mysqldump --single-transaction --no-tablespaces -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "$DB_USERNAME" "$DB_DATABASE" turfs sport_turf | gzip > "$stage/turfs-backup.sql.gz"
  unset DB_PASSWORD DB_USERNAME DB_HOST DB_PORT DB_DATABASE
  gzip -dc "$stage/turfs-backup.sql.gz" | grep -q 'CREATE TABLE `turfs`'
  gzip -dc "$stage/turfs-backup.sql.gz" | tail -1 | grep -q 'Dump completed'
  echo TURFS_TABLES_BACKED_UP
fi
tar -xzf "$HOME/$name.tar.gz" -C "$stage"
test -f "$stage/public/build/manifest.json"
for file in $files; do case "$file" in *.php) php -l "$stage/$file";; esac; done
mkdir -p "$public/build/assets"
cp -R "$stage/public/build/assets/." "$public/build/assets/"
find "$public/build" -type d -exec chmod 755 {} +
find "$public/build/assets" -type f -exec chmod 644 {} +
cd "$app"
php artisan down --retry=15
finish() {
  result=$?
  set +e
  if test "$result" -ne 0; then
    echo RESTORING_PREVIOUS_RELEASE
    php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); App\Models\Turf::withTrashed()->whereNull("turf_manager_id")->each(function ($t) { $t->sports()->detach(); $t->forceDelete(); });'
    php artisan migrate:rollback --force --path=database/migrations/2026_12_06_000002_allow_listing_only_complexes.php
    tar -xzf "$stage/previous-code.tar.gz" -C "$app"
    rm -rf "$app/database/migrations/2026_12_06_000002_allow_listing_only_complexes.php" "$app/database/data"
    php artisan route:clear
    php artisan config:cache
    chmod 600 bootstrap/cache/config.php
    tar -xzf "$stage/previous-build.tar.gz" -C "$public"
    find "$public/build" -type d -exec chmod 755 {} +
    find "$public/build" -type f -exec chmod 644 {} +
    echo PREVIOUS_RELEASE_RESTORE_ATTEMPTED
  fi
  php artisan up
}
trap finish EXIT
trap 'exit 1' HUP INT TERM
for file in $files; do
  mkdir -p "$(dirname "$app/$file")"
  cp "$stage/$file" "$app/$file"
  chmod 644 "$app/$file"
done
php artisan migrate --force --path=database/migrations/2026_12_06_000002_allow_listing_only_complexes.php
php artisan listings:import
php artisan route:clear
php artisan config:cache
chmod 600 bootstrap/cache/config.php
php <<'PHP' > "$stage/verify.out" 2>&1 || true
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$listings = App\Models\Turf::whereNull('turf_manager_id')->count();
if ($listings < 100) throw new RuntimeException("Only $listings listings imported.");
$owned = App\Models\Turf::whereNotNull('turf_manager_id')->where('is_approved', true)->whereHas('fields')->count();
if (App\Models\Turf::publiclyListed()->count() !== $listings + $owned) throw new RuntimeException('Public listing count mismatch.');
$routes = collect(app('router')->getRoutes())->map->uri();
if (!$routes->contains('api/admin/listings') || !$routes->contains('api/admin/turfs/{turf}/owner')) throw new RuntimeException('Listing routes missing.');
echo "VENUE_LISTINGS_READY: $listings listings, $owned owned complexes".PHP_EOL;
PHP
cat "$stage/verify.out"
grep -q '_READY' "$stage/verify.out"
cp "$stage/public/build/index.html" "$public/build/index.html"
chmod 644 "$public/build/index.html"
cp "$stage/public/build/manifest.json" "$public/build/manifest.pending"
chmod 644 "$public/build/manifest.pending"
mv "$public/build/manifest.pending" "$public/build/manifest.json"
php artisan queue:restart
php artisan up
trap - EXIT HUP INT TERM
echo SPORTEVO_VENUE_LISTINGS_RELEASE_COMPLETE
'@
    $command = $command.Replace('STAGE_NAME', $name).Replace('FILE_LIST', ($files -join ' ')).Replace("`r`n", "`n")
    $encoded = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($command))
    & ssh -p 65002 -o ConnectTimeout=20 $remote "echo $encoded | base64 -d | sh 2>&1" | Tee-Object -FilePath $logPath
    if ($LASTEXITCODE -ne 0) { throw 'Activation failed; restoration of the previous release was attempted. See the log. Retry with -Resume.' }
} catch { Write-Host $_ -ForegroundColor Red; $failed = $true }
if ([Environment]::UserInteractive -and -not [Console]::IsInputRedirected) { Read-Host 'Press Enter to close this window' }
if ($failed) { exit 1 }
