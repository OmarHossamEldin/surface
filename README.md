<p align="center">
  <img alt="SurfacePHP" src="resources/branding/logo-banner.png" width="440">
</p>

<p align="center"><strong>Native apps. Pure PHP. Everywhere.</strong></p>

<p align="center">
  Build native desktop and mobile applications with PHP.<br>
  Powered by Rust, NSH and an embedded Zend Engine.
</p>

<p align="center">
  <a href="#installation">Installation</a> ·
  <a href="#features">Features</a> ·
  <a href="#platform-support">Platforms</a> ·
  <a href="#surface-go">Surface Go</a> ·
  <a href="#documentation">Documentation</a> ·
  <a href="#roadmap">Roadmap</a> ·
  <a href="#license">License</a>
</p>

<p align="center">
  <img alt="Preview 0.1.0" src="https://img.shields.io/badge/version-0.1.0--preview-orange">
  <img alt="PHP 8.4.1+" src="https://img.shields.io/badge/PHP-8.4.1%2B-777BB4?logo=php&logoColor=white">
  <img alt="Built with Rust" src="https://img.shields.io/badge/Rust-native-black?logo=rust&logoColor=white">
  <a href="LICENSE"><img alt="MIT license" src="https://img.shields.io/badge/license-MIT-green"></a>
</p>

## What is SurfacePHP?

SurfacePHP is an open-source, framework-independent application platform.
Write application logic and declarative UI in PHP, render native controls
through NSH, and package applications with an embedded PHP runtime.

| Native Mode | Web Mode |
| --- | --- |
| Build new applications using native UI components, without Electron or WebView. | Turn existing PHP websites into desktop or mobile applications using a system WebView. |
| Reactive state, Tailwind styling, native animations and device APIs. | Keep Laravel Blade, Livewire, Symfony Twig and JavaScript frontends. |

## Features

- **Native UI:** 118 NSH 0.9 components, themes, animation, Canvas and native events.
- **Embedded PHP:** packaged applications do not require system PHP.
- **Reactive state:** Signals, keyed rendering and state-preserving desktop live reload.
- **Surface Go:** preview native PHP applications on Android without rebuilding the APK.
- **Native plugins:** independent Composer packages for device capabilities.
- **Flexible packaging:** desktop application bundles, Linux packages and Android APKs.
- **Developer CLI:** initialize, run, check, build and update applications and SDKs.

## Installation

Install on Linux or macOS (or Windows with Git Bash):

```sh
curl -fsSL https://github.com/surfacephp/surface/releases/latest/download/install.sh | sh
```

The installer detects your OS and architecture, verifies the SDK archive,
and installs it into `~/.surfacephp/sdk`. Add that directory to your `PATH`,
then verify:

```sh
surface --version
```

The prebuilt SDK includes the PHP runtime and native engine. Manual downloads
are available from [GitHub Releases](../../releases/latest).

**[Getting started →](docs/wiki/Getting-Started.md)** ·
[Build from source](docs/wiki/Development.md)

## Platform support

SurfacePHP is currently in developer preview (`0.1.0`).

| Platform | Native Mode | Web Mode |
| --- | --- | --- |
| Linux x86_64 | Verified | Verified (PHP, Laravel, Symfony) |
| Android ARM64 / x86_64 | Both built; x86_64 emulator tested | Plain PHP verified on x86_64 |
| Windows x64 | Cross-built and runtime smoke-tested | Experimental |
| macOS ARM64 | SDK built; native runtime smoke verified | Planned |
| iOS / iPadOS | ARM64 simulator smoke verified; physical devices pending | Planned |
| tvOS | Upstream runner unavailable | Planned |

Production release signing, store submission and broader platform validation are pending.

## Surface Go

Surface Go is a standalone Android development client. Connect to a local
development server using a QR code, preview native UI on your phone, and see
PHP changes instantly while retaining compatible application state.

The development build includes recent projects, appearance settings,
23 native plugins and 10 NSH feature packages. Additional native plugins
require a new client build.

[Learn more about Surface Go →](docs/wiki/Surface-Go.md)

## Native plugins

Device · Clipboard · Files · Notifications · Network · Secure Storage ·
Camera · Biometrics · Haptics · Location · Share · Permissions.

Each plugin is an independent Composer package. Platform coverage varies.
See the [platform capabilities matrix](docs/plugin-platforms.md).

## Documentation

Examples, installation instructions, CLI reference and API guides are
organized as [Wiki pages](docs/wiki/Home.md).

| Guide | Description |
| --- | --- |
| [Getting started](docs/wiki/Getting-Started.md) | Installation, first application, CLI and packaging |
| [Native API](docs/wiki/Native-API.md) | Components, services, callbacks and plugins |
| [Surface Go](docs/wiki/Surface-Go.md) | Android development preview |
| [Development](docs/wiki/Development.md) | Engine builds and contributor testing |
| [Architecture](docs/architecture.md) | Runtime internals and design |

## Roadmap

| Version | Milestone |
| --- | --- |
| `0.1.0` | Current developer preview |
| `0.1.1` | First installable preview |
| `0.1.2` | Platform verification |
| `0.2.0` | Native SDK maturity |
| `0.3.0` | Advanced Web and hybrid applications |
| `0.4.0` | Mobile developer experience |
| `0.9.0` | Public beta and API stabilization |
| `1.0.0` | First stable release |

[Detailed roadmap and release criteria →](docs/wiki/Roadmap.md)

## License

SurfacePHP is [MIT licensed](LICENSE). Bundled dependencies remain under
their own licenses.
