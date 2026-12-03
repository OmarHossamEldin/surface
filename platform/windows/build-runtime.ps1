$ErrorActionPreference = 'Stop'
$root = (Resolve-Path "$PSScriptRoot/../..").Path
$version = '8.5.12'
$work = Join-Path $root ".surface/windows/php-$version"
$base = 'https://windows.php.net/downloads/releases/archives'

function Expand-VerifiedArchive($name, $hash, $destination) {
    $archive = Join-Path $work $name
    if (-not (Test-Path $archive)) {
        Invoke-WebRequest -Uri "$base/$name" -OutFile "$archive.download"
        Move-Item "$archive.download" $archive
    }
    if ((Get-FileHash -Algorithm SHA256 $archive).Hash -ne $hash) {
        throw "SHA256 mismatch: $archive"
    }
    Expand-Archive -LiteralPath $archive -DestinationPath $destination -Force
}

New-Item -ItemType Directory -Force $work | Out-Null
Expand-VerifiedArchive "php-$version-nts-Win32-vs17-x64.zip" `
    '2ab242af38d76bdf417cde5ec048b1bcd76a5a40f39a3d15d5f046f38571c477' "$work/runtime"
Expand-VerifiedArchive "php-devel-pack-$version-nts-Win32-vs17-x64.zip" `
    'f4294e32aa6990d8b8dd4381ae82c7370827e1d8cc02198e8d404727592558c2' "$work/devel"

foreach ($file in @('runtime/php.exe', 'runtime/php8.dll', 'runtime/php8embed.lib',
    "devel/php-$version-devel-vs17-x64/include/sapi/embed/php_embed.h")) {
    if (-not (Test-Path "$work/$file" -PathType Leaf)) {
        throw "Missing PHP SDK file: $file"
    }
}
Write-Host "Official PHP runtime and development headers installed at $work"
