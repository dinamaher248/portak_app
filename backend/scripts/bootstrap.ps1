<#
Installs the Laravel skeleton INTO backend\ without overwriting any file that
already exists here (our .env.example, bootstrap\app.php, routes, config,
app\ code, tests... always win), then installs dependencies via Composer.
Safe to re-run: if backend\artisan exists it only runs `composer install`.

Usage (from backend\):
  powershell -ExecutionPolicy Bypass -File .\scripts\bootstrap.ps1
#>
$ErrorActionPreference = 'Stop'

$BackendDir = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$LaravelConstraint = if ($env:LARAVEL_CONSTRAINT) { $env:LARAVEL_CONSTRAINT } else { '^12.0' }

function Fail([string]$Message) { Write-Host "ERROR: $Message" -ForegroundColor Red; exit 1 }
function Invoke-Native([scriptblock]$Command, [string]$What) {
    & $Command
    if ($LASTEXITCODE -ne 0) { Fail "$What failed (exit code $LASTEXITCODE)." }
}

if (-not (Get-Command php -ErrorAction SilentlyContinue)) { Fail 'PHP not found in PATH (need PHP >= 8.2).' }
if (-not (Get-Command composer -ErrorAction SilentlyContinue)) { Fail 'Composer not found in PATH.' }

$phpVersion = (& php -r 'echo PHP_VERSION;').Trim()
if ([version]($phpVersion -replace '[^0-9.].*$', '') -lt [version]'8.2.0') { Fail "PHP >= 8.2 required (found $phpVersion)." }

$loaded = (& php -m) | ForEach-Object { $_.Trim().ToLowerInvariant() }
$required = 'mbstring', 'openssl', 'pdo_pgsql', 'pgsql', 'fileinfo', 'curl', 'tokenizer', 'xml', 'ctype', 'json', 'pdo_sqlite'
$missing = $required | Where-Object { $loaded -notcontains $_ }
if ($missing) { Fail "Missing PHP extensions: $($missing -join ', ') (enable them in php.ini; pdo_sqlite is used by the test suite)." }

Set-Location $BackendDir

if (-not (Test-Path (Join-Path $BackendDir 'artisan'))) {
    $tmp = Join-Path ([System.IO.Path]::GetTempPath()) ("portak-laravel-" + [guid]::NewGuid().ToString('N'))
    try {
        $skeleton = Join-Path $tmp 'skeleton'
        Write-Host ">> Downloading Laravel skeleton (laravel/laravel:$LaravelConstraint)"
        Invoke-Native { composer create-project "laravel/laravel:$LaravelConstraint" $skeleton --no-install --no-scripts --no-interaction --prefer-dist } 'composer create-project'

        Write-Host '>> Copying skeleton files (existing files are never overwritten)'
        $root = (Resolve-Path $skeleton).Path
        Get-ChildItem -LiteralPath $root -Recurse -File -Force | ForEach-Object {
            $relative = $_.FullName.Substring($root.Length).TrimStart('\', '/')
            $destination = Join-Path $BackendDir $relative
            if (-not (Test-Path -LiteralPath $destination)) {
                New-Item -ItemType Directory -Force -Path (Split-Path -Parent $destination) | Out-Null
                Copy-Item -LiteralPath $_.FullName -Destination $destination
            }
        }
    }
    finally {
        if (Test-Path $tmp) { Remove-Item -Recurse -Force $tmp }
    }
}
else {
    Write-Host '>> backend\artisan already exists - skipping skeleton download'
}

if (-not (Test-Path '.env')) { Copy-Item '.env.example' '.env' }

Write-Host '>> Installing PHP dependencies'
Invoke-Native { composer install --no-interaction --prefer-dist } 'composer install'

if (-not (Select-String -Path '.env' -Pattern '^APP_KEY=.+' -Quiet)) {
    Invoke-Native { php artisan key:generate --ansi } 'php artisan key:generate'
}

Write-Host @'

Done. Next steps (from backend\):
  1. Create the PostgreSQL database/user (see README) and set DB_* in .env
  2. php artisan migrate
  3. php artisan test
  4. php artisan serve   ->  http://127.0.0.1:8000/api/v1/health
'@
