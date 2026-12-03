param(
    [Parameter(Position=0, Mandatory=$true)]
    [ValidateSet('run', 'check', 'new', 'build')][string]$Command,
    [Parameter(Position=1)][string]$Project = '.',
    [Parameter(Position=2)][string]$Output
)
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot

if ($Command -eq 'new') {
    if (Test-Path $Project) { throw "Project already exists: $Project" }
    New-Item -ItemType Directory $Project | Out-Null
    Copy-Item "$root/templates/app.php", "$root/templates/composer.json" $Project
    exit 0
}

$app = (Resolve-Path "$Project/app.php").Path
$projectDir = Split-Path -Parent $app

function Stage-NativePlugins($destination) {
    New-Item -ItemType Directory -Force $destination | Out-Null
    if (Test-Path "$projectDir/vendor/composer/installed.json") {
        python "$root/stage-plugins.py" $projectDir 'windows/x64' $destination "$root/plugins"
        if ($LASTEXITCODE -ne 0) { throw 'Native plugin staging failed.' }
    }
}

if ($Command -eq 'build') {
    if (-not $Output) { $Output = "$projectDir.surface" }
    $outputDir = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($Output)
    if ((Test-Path $outputDir) -or
        $outputDir.StartsWith("$projectDir\", [StringComparison]::OrdinalIgnoreCase)) {
        throw "Output must be a new directory outside the project: $outputDir"
    }
    $parent = Split-Path -Parent $outputDir
    if (-not (Test-Path $parent -PathType Container)) {
        throw "Output parent does not exist: $parent"
    }
    $staging = Join-Path $parent ('.surface-build-' + [Guid]::NewGuid())
    try {
        New-Item -ItemType Directory "$staging/app" -Force | Out-Null
        Copy-Item "$root/surface-native.exe", "$root/php.exe", "$root/*.dll",
            "$root/ext", "$root/sdk", "$root/makepad-resources", "$root/php.ini", "$root/surface.ps1",
            "$root/surface.cmd", "$root/LICENSE", "$root/PHP-LICENSE" $staging -Recurse
        Stage-NativePlugins "$staging/app-plugins"
        # Windows ships bsdtar; keep installed Composer dependencies but
        # exclude local build state and conventional environment secrets.
        $archive = "$staging/project.tar"
        tar.exe -cf $archive -C $projectDir --exclude=.git --exclude=.surface `
            --exclude=target --exclude=.env --exclude='.env.*' --exclude=auth.json `
            --exclude=.npmrc --exclude='*.pem' --exclude='*.key' --exclude='*.p12' `
            --exclude='*.pfx' --exclude=id_rsa --exclude=id_ed25519 .
        if ($LASTEXITCODE -ne 0) { throw 'Project archive failed.' }
        tar.exe -xf $archive -C "$staging/app"
        if ($LASTEXITCODE -ne 0) { throw 'Project extraction failed.' }
        Remove-Item -LiteralPath $archive
        Set-Content "$staging/run.cmd" -Encoding ASCII -Value @(
            '@echo off',
            'call "%~dp0surface.cmd" run "%~dp0app"',
            'exit /b %ERRORLEVEL%'
        )
        Move-Item -LiteralPath $staging -Destination $outputDir
        Write-Host "Native app installed at $outputDir\run.cmd"
    } finally {
        if (Test-Path $staging) { Remove-Item -LiteralPath $staging -Recurse -Force }
    }
    exit 0
}
$env:SURFACE_AUTOLOAD = "$root/sdk/autoload.php"
$env:SURFACE_MAKEPAD_PACKAGE_DIR = "$root/makepad-resources"
# PHP's embed SAPI uses php.ini to enable the DLL extensions.
$ini = Join-Path $root 'php.ini'
$env:PHPRC = $ini
$env:SURFACE_PHP_EXTENSION_DIR = "$root/ext"
if (Test-Path "$root/app-plugins") {
    $env:SURFACE_PLUGIN_DIR = "$root/app-plugins"
    $temporaryPlugins = $null
} else {
    $temporaryPlugins = Join-Path ([IO.Path]::GetTempPath()) ('surface-plugins-' + [Guid]::NewGuid())
    $env:SURFACE_PLUGIN_DIR = $temporaryPlugins
}
Push-Location $projectDir
try {
    if ($temporaryPlugins) {
        Stage-NativePlugins $temporaryPlugins
    }
    if ($Command -eq 'check') {
        & "$root/surface-native.exe" --check $app
    } else {
        & "$root/surface-native.exe" $app
    }
    $code = $LASTEXITCODE
} finally {
    Pop-Location
    if ($temporaryPlugins -and (Test-Path $temporaryPlugins)) {
        Remove-Item -LiteralPath $temporaryPlugins -Recurse -Force
    }
}
exit $code
