# Install the per-user Surface CLI. Download the runtime only on first use.
& {
    $ErrorActionPreference = 'Stop'
    if ($env:OS -ne 'Windows_NT' -or -not [Environment]::Is64BitOperatingSystem) {
        throw 'SurfacePHP requires 64-bit Windows.'
    }
    $bin = Join-Path $HOME '.surfacephp\bin'
    $command = Join-Path $bin 'surface.cmd'
    $bootstrap = Join-Path $bin 'surface-bootstrap.ps1'
    $launcher = (@'
@echo off
setlocal
if not exist "%~dp0..\sdk\surface.cmd" (
    powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0surface-bootstrap.ps1"
    if errorlevel 1 exit /b 1
)
"%~dp0..\sdk\surface.cmd" %*
'@) -replace '\r?\n', "`r`n"
    if ((Test-Path -LiteralPath $command) -and ((Get-Content -Raw -LiteralPath $command).Trim() -ne $launcher.Trim())) {
        throw "Another launcher already exists at $command"
    }
    $firstRun = {
        $ErrorActionPreference = 'Stop'
        $ProgressPreference = 'SilentlyContinue'
        $root = Split-Path -Parent $PSScriptRoot
        $sdk = Join-Path $root 'sdk'
        if (Test-Path -LiteralPath $sdk) {
            throw "Incomplete SurfacePHP installation at $sdk"
        }
        $base = 'https://github.com/SurfacePHP/surface/releases/latest/download'
        $stage = Join-Path $root ([Guid]::NewGuid().ToString())
        New-Item -ItemType Directory -Path $stage | Out-Null
        try {
            [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
            Invoke-WebRequest "$base/install-windows-x64.txt" -UseBasicParsing -OutFile "$stage\manifest.txt"
            $manifest = Get-Content -LiteralPath "$stage\manifest.txt" -Raw
            if ($manifest -notmatch '^(\d+\.\d+\.\d+) ([0-9a-f]{64})\s*$') {
                throw 'Invalid SurfacePHP release manifest.'
            }
            $version = $Matches[1]
            $hash = $Matches[2]
            [Console]::Error.WriteLine("Installing SurfacePHP $version for Windows x64...")
            $zip = Join-Path $stage 'surface.zip'
            Invoke-WebRequest "$base/surface-sdk-windows-x64.zip" -UseBasicParsing -OutFile $zip
            if ((Get-FileHash -LiteralPath $zip -Algorithm SHA256).Hash -ne $hash) {
                throw 'SurfacePHP download failed SHA-256 verification.'
            }
            $files = Join-Path $stage 'files'
            Add-Type -AssemblyName System.IO.Compression.FileSystem
            [IO.Compression.ZipFile]::ExtractToDirectory($zip, $files)
            foreach ($name in 'surface.cmd', 'surface-native.exe', 'php.exe', 'sdk-version') {
                if (!(Test-Path -LiteralPath (Join-Path $files $name) -PathType Leaf)) {
                    throw "Missing SurfacePHP file: $name"
                }
            }
            if ((Get-Content -Raw -LiteralPath "$files\sdk-version").Trim() -ne $version) {
                throw 'SurfacePHP version mismatch.'
            }
            Set-Content -LiteralPath "$files\release-index-url" -Encoding ASCII -Value "$base/release-index.json"
            [IO.Directory]::Move($files, $sdk)
        } finally {
            Remove-Item -LiteralPath $stage -Recurse -Force
        }
    }
    New-Item -ItemType Directory -Path $bin -Force | Out-Null
    Set-Content -LiteralPath $bootstrap -Encoding ASCII -Value $firstRun.ToString()
    Set-Content -LiteralPath $command -Encoding ASCII -Value $launcher
    $userPath = [Environment]::GetEnvironmentVariable('Path', 'User')
    if ($userPath -split ';' -notcontains $bin) {
        [Environment]::SetEnvironmentVariable('Path', "$bin;$userPath", 'User')
    }
    if ($env:Path -split ';' -notcontains $bin) {
        $env:Path = "$bin;$env:Path"
    }
    Write-Host 'Installed Surface CLI.'
}
