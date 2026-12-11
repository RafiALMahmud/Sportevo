param([switch]$Resume)
$ErrorActionPreference = 'Stop'
$workspacePath = Split-Path -Parent $PSScriptRoot
$backendPath = Join-Path $workspacePath 'backend'
$packagePath = Join-Path $backendPath 'storage/app/private/hostinger-deploy'
$archive = Join-Path $packagePath 'display-picture-release.tar.gz'
$statePath = Join-Path $packagePath 'display-picture-release-state.json'
$logPath = Join-Path $backendPath 'storage/logs/hostinger-display-picture.log'
$files = @(
    'app/Models/Turf.php',
    'app/Models/Field.php'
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
Write-Host 'Deploying consistent display pictures (first photo of the first field).'
Write-Host 'The turfs table is backed up first. Data, photos, credentials and keys are preserved.'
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
  tar -czf "$stage/previous-code.tar.gz" -C "$app" app routes resources/views database/migrations bootstrap/cache
  tar -czf "$stage/previous-build.tar.gz" -C "$public" build
  # Back up the table the migration changes; credentials go through the environment, not argv.
  cd "$app"
  eval "$(php -r 'require "vendor/autoload.php"; $e=Dotenv\Dotenv::parse(file_get_contents(".env")); foreach(["DB_HOST","DB_PORT","DB_DATABASE","DB_USERNAME","DB_PASSWORD"] as $k) echo "export ",$k,"=",escapeshellarg($e[$k]??""),PHP_EOL;')"
  MYSQL_PWD="$DB_PASSWORD" mysqldump --single-transaction --no-tablespaces -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "$DB_USERNAME" "$DB_DATABASE" turfs | gzip > "$stage/turfs-backup.sql.gz"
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
    tar -xzf "$stage/previous-code.tar.gz" -C "$app"
    php artisan view:clear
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
php artisan view:clear
php artisan route:clear
php artisan config:cache
chmod 600 bootstrap/cache/config.php
php <<'PHP' > "$stage/verify.out" 2>&1 || true
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$sql = (new App\Models\Turf)->photos()->toSql();
if (!str_contains($sql, 'order by "field_id" asc, "sort_order" asc, "id" asc') && !str_contains($sql, 'order by `field_id` asc, `sort_order` asc, `id` asc')) throw new RuntimeException('Photo ordering not applied: '.$sql);
foreach (App\Models\Turf::publiclyListed()->whereHas('photos')->with(['photos' => fn ($q) => $q->limit(1)])->get() as $turf) echo 'DISPLAY_PICTURE '.$turf->name.': '.basename($turf->photos->first()->path).PHP_EOL;
echo 'DISPLAY_PICTURE_READY'.PHP_EOL;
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
echo SPORTEVO_DISPLAY_PICTURE_RELEASE_COMPLETE
'@
    $command = $command.Replace('STAGE_NAME', $name).Replace('FILE_LIST', ($files -join ' ')).Replace("`r`n", "`n")
    $encoded = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($command))
    & ssh -p 65002 -o ConnectTimeout=20 $remote "echo $encoded | base64 -d | sh 2>&1" | Tee-Object -FilePath $logPath
    if ($LASTEXITCODE -ne 0) { throw 'Activation failed; restoration of the previous release was attempted. See the log. Retry with -Resume.' }
} catch { Write-Host $_ -ForegroundColor Red; $failed = $true }
if ([Environment]::UserInteractive -and -not [Console]::IsInputRedirected) { Read-Host 'Press Enter to close this window' }
if ($failed) { exit 1 }
