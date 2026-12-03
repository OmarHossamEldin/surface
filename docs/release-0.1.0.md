# SurfacePHP 0.1.0 developer preview

SurfacePHP lets PHP developers write GPU-rendered applications using
ordinary PHP, without requiring Laravel, Electron or a WebView in Native
Mode. Web Mode instead packages an existing PHP website with a local PHP
backend and system WebView.

## Included

- Linux x86_64 and Android ARM64/x86_64 Native Mode.
- Declarative components, events, state, navigation, DI and storage.
- An optional native plugin ABI and Device plugin example.
- Interactive initialization and unified run/build commands.
- Linux AppImage, Flatpak, Arch, DEB and RPM packagers.
- Linux Web Mode, verified with real Laravel Blade and Symfony Twig.
- Experimental Android Web Mode for plain PHP.
- Windows x64 cross-compiled runtime, plus macOS and Apple mobile build
  scripts for contributors to validate.

## Known limitations

- Windows, macOS, iOS and tvOS are not yet execution-verified.
- Native plugins use a synchronous ABI. Platform capability plugins and
  hybrid UI are planned for independent releases.
- Android Web Mode is not yet verified with Laravel/Symfony; its PHP
  extension set is smaller than the Linux runtime.
- Linux packages require compatible system libraries and graphics drivers.
- Android builds are debug-signed; store delivery is not part of this preview.

See [verification evidence](mvp.md) and [architecture](architecture.md).
