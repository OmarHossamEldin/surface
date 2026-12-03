param(
    [ValidateSet('release', 'dev')][string]$Profile = 'release'
)
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path "$PSScriptRoot/../..").Path
$work = Join-Path $root '.surface/windows/php-8.5.12'
$target = 'x86_64-pc-windows-msvc'
$php = Join-Path $work 'runtime'
$includes = Join-Path $work 'devel/php-8.5.12-devel-vs17-x64/include'
$destination = Join-Path $root "dist/surface-sdk-windows-x64-$Profile"
$buildProfile = if ($Profile -eq 'dev') { 'debug' } else { $Profile }

if (-not (Test-Path "$php/php8embed.lib")) {
    & "$PSScriptRoot/build-runtime.ps1"
}
if (-not (Test-Path "$includes/main/php.h")) {
    throw 'PHP headers missing; run build-runtime.ps1.'
}

$settings = @{
    PHP_INCLUDE_DIRS = (@($includes, "$includes/main", "$includes/Zend", "$includes/TSRM", "$includes/ext") -join ';')
    PHP_LIB_DIR = $php
    PHP_LINK_KIND = 'static'
    PHP_LINK_NAME = 'php8embed'
    CFLAGS = '/DPHP_WIN32 /DZEND_WIN32 /DWIN32 /DENABLE_INTSAFE_SIGNED_FUNCTIONS'
}
$previous = @{}
Push-Location $root
try {
    foreach ($key in $settings.Keys) {
        $previous[$key] = [Environment]::GetEnvironmentVariable($key)
        [Environment]::SetEnvironmentVariable($key, $settings[$key])
    }
    cargo build --locked --target $target --profile $Profile --bin surface
    if ($LASTEXITCODE -ne 0) { throw 'SurfacePHP build failed.' }
    $metadataJson = cargo metadata --locked --format-version 1
    if ($LASTEXITCODE -ne 0) { throw 'Cargo metadata failed.' }
    $metadata = $metadataJson | ConvertFrom-Json
} finally {
    foreach ($key in $settings.Keys) {
        [Environment]::SetEnvironmentVariable($key, $previous[$key])
    }
    Pop-Location
}

New-Item -ItemType Directory -Force "$destination/sdk", "$destination/ext" | Out-Null
Copy-Item "$root/target/$target/$buildProfile/surface.exe" "$destination/surface-native.exe" -Force
Copy-Item "$php/php.exe", "$php/*.dll" $destination -Force
# Enable extensions matching the Linux runtime feature set.
$extensions = @('pdo_sqlite', 'sqlite3', 'openssl', 'curl', 'mbstring', 'intl', 'zip', 'sodium', 'fileinfo')
foreach ($extension in $extensions) {
    Copy-Item "$php/ext/php_$extension.dll" "$destination/ext" -Force
}
Copy-Item "$root/src", "$root/autoload.php" "$destination/sdk" -Recurse -Force
# Makepad 1.0 loads its fonts and theme assets from crate resources.
foreach ($package in $metadata.packages) {
    if ($package.name -like 'makepad-*') {
        $resources = Join-Path (Split-Path -Parent $package.manifest_path) 'resources'
        if (Test-Path $resources -PathType Container) {
            $name = $package.name.Replace('-', '_')
            $crate = Join-Path "$destination/makepad-resources" $name
            New-Item -ItemType Directory -Force $crate | Out-Null
            Copy-Item $resources $crate -Recurse -Force
        }
    }
}
Copy-Item "$root/templates" $destination -Recurse -Force
Copy-Item "$root/scripts/stage-plugins.py" $destination -Force
if (Test-Path "$root/.surface/plugins/windows/x64") {
    New-Item -ItemType Directory -Force "$destination/plugins/windows/x64" | Out-Null
    Copy-Item "$root/.surface/plugins/windows/x64/*" "$destination/plugins/windows/x64" -Force
}
Copy-Item "$root/LICENSE" $destination -Force
Copy-Item "$php/license.txt" "$destination/PHP-LICENSE" -Force
Copy-Item "$PSScriptRoot/php.ini" $destination -Force
Copy-Item "$PSScriptRoot/surface.ps1", "$PSScriptRoot/surface.cmd" $destination -Force
Write-Host "Windows SDK installed at $destination"
