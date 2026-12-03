# Windows Native SDK (x64)

Run from a Windows x64 machine with Visual Studio 2022 C++ build tools,
Windows SDK and Rust's `x86_64-pc-windows-msvc` target installed. The
Microsoft Visual C++ 2015–2022 x64 Redistributable is needed on machines
running the SDK.

From the repository in PowerShell:

```powershell
rustup target add x86_64-pc-windows-msvc
.\platform\windows\build-runtime.ps1
.\platform\windows\build-sdk.ps1
$sdk = "$PWD\dist\surface-sdk-windows-x64-release"
& "$sdk\surface.cmd" check "$PWD\tests\runtime"
& "$sdk\surface.cmd" new "$env:TEMP\surface-windows-demo"
& "$sdk\surface.cmd" check "$env:TEMP\surface-windows-demo"
& "$sdk\surface.cmd" run "$env:TEMP\surface-windows-demo"
& "$sdk\surface.cmd" build "$env:TEMP\surface-windows-demo"
& "$env:TEMP\surface-windows-demo.surface\run.cmd"
```

The runtime test checks the embedded extension set and in-memory SQLite;
the demo's `check` prints its count before and after two button events.
The `run` command opens the Makepad UI; click Increment to verify interaction.
The SDK directory can be copied as a unit to another Windows machine.
`surface.cmd` supports `new`, `check`, `run`, and `build` for Native
projects. `build` creates a portable application folder with `run.cmd`,
the required runtime libraries and the project source and dependencies.
Projects with Composer-installed native plugins require Python 3 on the
SDK machine to stage their Windows DLLs from the `windows/x64` cache.
The SDK also contains Makepad's crate resources, located at runtime by
`SURFACE_MAKEPAD_PACKAGE_DIR`, so the target machine does not need Rust or
the original Cargo registry.

## PHP evidence

The two exact official PHP 8.5.12 non-thread-safe VS17 x64 archives are
downloaded from the [official Windows release archive](https://windows.php.net/downloads/releases/archives/)
and their SHA-256 digests checked before extraction. `php8.dll` is the
core PHP library; it does not export `php_embed_init`,
`php_embed_shutdown`, or `php_embed_module`. The official runtime ZIP
additionally contains `php8embed.lib`, a static Embed SAPI archive
containing the PHP DLL imports and the actual Embed implementation.

Inspected on Linux using:

```text
$ llvm-readobj --coff-exports php8.dll | grep -E 'Name: (php_embed|php_module_startup|php_request_startup|sapi_startup)'
  Name: php_module_startup
  Name: php_request_startup
  Name: sapi_startup
$ llvm-nm php8embed.lib | grep ' [TD] php_embed_'
00000000 T php_embed_init
00000000 D php_embed_module
00000160 T php_embed_shutdown
```

The development ZIP contains the corresponding `sapi/embed/php_embed.h`
and `php8.lib`; the build links `php8embed.lib` from the runtime ZIP.
Makepad 1.0.0 includes a Win32 / Direct3D 11 backend. The SDK builds only
the Native runtime; the Web backend requires a separate WebView2
implementation.

## Build verification

On Linux, using the installed `cargo-xwin` toolchain, matching official
PHP archives and a case-corrected Windows SDK header include path:

```text
$ cargo xwin build --locked --target x86_64-pc-windows-msvc --bin surface
    Finished `dev` profile [unoptimized + debuginfo] target(s) in 1m 17s
$ file target/x86_64-pc-windows-msvc/debug/surface.exe
PE32+ executable for MS Windows 6.00 (console), x86-64, 6 sections
$ llvm-readobj --coff-imports target/x86_64-pc-windows-msvc/debug/surface.exe
  Name: php8.dll
  Name: user32.dll
  Name: d3d11.dll
```

The build reported an optional missing debug PDB for the official
`php_embed.obj`; linking succeeded. The PowerShell scripts, embedded
PHP execution and GUI behavior still require testing on Windows
using the commands above.
