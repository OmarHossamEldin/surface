<p align="center">
  <img src="resources/branding/logo-banner.png" alt="SurfacePHP" width="100%">
</p>

<p align="center">
  <strong>Build native desktop and mobile apps in plain PHP.</strong><br>
  Native UI by NSH. Rust runtime. Embedded Zend Engine.
</p>

<p align="center">
  <a href="https://github.com/SurfacePHP/surface/releases/tag/v0.1.1"><img alt="Private preview 0.1.1" src="https://img.shields.io/badge/preview-0.1.1-444950?style=flat-square&amp;logo=github"></a>
  <img alt="PHP 8.4.1+" src="https://img.shields.io/badge/PHP-8.4.1%2B-777BB4?style=flat-square&amp;logo=php&amp;logoColor=white">
  <a href="#packagist"><img alt="Packagist installs: not published" src="https://img.shields.io/badge/Packagist%20installs-not%20published-444950?style=flat-square&amp;logo=packagist&amp;logoColor=f28d1a"></a>
  <!-- Replace the preview badge on publication:
  <a href="https://packagist.org/packages/surfacephp/surface"><img alt="Packagist downloads" src="https://img.shields.io/packagist/dt/surfacephp/surface?style=flat-square&amp;logo=packagist&amp;logoColor=f28d1a&amp;label=downloads&amp;color=14765e"></a>
  -->
  <a href="docs/plugins.md"><img alt="33 official plugins" src="https://img.shields.io/badge/plugins-33-14765e?style=flat-square"></a>
  <a href="LICENSE"><img alt="MIT license" src="https://img.shields.io/badge/license-MIT-444950?style=flat-square"></a>
  <a href="#sponsors"><img alt="Sponsor: Layeron" src="https://img.shields.io/badge/Sponsor-Layeron-25272b?style=flat-square&amp;logo=githubsponsors&amp;logoColor=ff91c1"></a>
</p>

<p align="center">
  <a href="#installation">Installation</a> ·
  <a href="#features">Features</a> ·
  <a href="#surface-go">Surface Go</a> ·
  <a href="#documentation">Documentation</a> ·
  <a href="#sponsors">Sponsors</a>
</p>

## Choose how to build

[![Native UI, a web page and a hybrid screen combining both](resources/branding/modes.png)](resources/branding/modes.png)

| [Native](docs/wiki/Native-API.md) | [Web](docs/wiki/Getting-Started.md) | [Hybrid](docs/wiki/Hybrid.md) |
| :--- | :--- | :--- |
| Write reactive screens in PHP. Render native controls without a JavaScript runtime. | Package an existing PHP site with a local server and system WebView. | Open a local PHP page inside native navigation and return through named actions. |

**Private preview:** `0.1.1` is available to invited developers. This branch targets `0.3.0`. Hybrid and server-side Web plugins are currently verified on Linux x64.

## Installation

Sign in to GitHub CLI with access to the private repository. For Linux x64:

```sh
gh release download v0.1.1 -R SurfacePHP/surface -D surface-sdk \
  -p install.sh -p install-linux-x64.txt -p surface-sdk-linux-x64.zip -p release-index.json
SURFACE_RELEASE_BASE="file://$PWD/surface-sdk" sh surface-sdk/install.sh
export PATH="$HOME/.surfacephp/sdk:$PATH"
surface --version
```

The installer verifies the archive's SHA-256 checksum. The SDK includes PHP.
Keep the downloaded directory for local updates.

[Windows x64 and macOS ARM64 downloads](https://github.com/SurfacePHP/surface/releases/tag/v0.1.1) · [First application](docs/wiki/Getting-Started.md) · [Build from source](docs/wiki/Development.md)

### Packagist

`surfacephp/surface` is not yet published on Packagist. Once available, add the PHP API to an existing Composer project with:

```sh
composer require surfacephp/surface
```

The native runtime and CLI come with the SDK. Projects created with `surface new` already use its PHP API. See [offline plugin installation](docs/plugins.md#offline-installation-in-private-candidate-sdks) for private development builds.

## Features

- **Native controls** - 118 NSH components with Tailwind classes, themes and native events.
- **Live reload** - edit PHP and keep compatible Signal values across desktop restarts.
- **Existing websites** - run Blade, Livewire, Twig and JavaScript frontends in Web Mode.
- **Optional plugins** - choose from 33 Composer packages, including maps, Bluetooth, charts and QR scanning.
- **Standalone builds** - ship the embedded runtime with your app. Users don't need PHP or Composer.

## Surface Go

[![PHP code on a computer, native screens on Android and events flowing back](resources/branding/preview.png)](resources/branding/preview.png)

[Surface Go](https://github.com/SurfacePHP/go) previews native apps on Android. Run PHP on your computer, pair by QR code or token, and interact with native controls on your phone. The development client includes all 33 official packages.

**[Pair an Android device →](docs/wiki/Surface-Go.md)**

## Documentation

Editable FigCraft illustrations: [App modes](resources/branding/modes.figcraft) · [Surface Go](resources/branding/preview.figcraft)

| Guide | Topics |
| :--- | :--- |
| [Getting started](docs/wiki/Getting-Started.md) | First app, CLI, live reload and packaging |
| [Native API](docs/wiki/Native-API.md) | Components, services and callbacks |
| [Web and Hybrid](docs/wiki/Hybrid.md) | Local routes, WebView actions and native plugins |
| [Plugin catalog](docs/plugins.md) | Installation and [platform support](docs/plugin-platforms.md) |
| [Development](docs/wiki/Development.md) | Runtime builds, testing and [architecture](docs/architecture.md) |
| [Roadmap](docs/wiki/Roadmap.md) | Platform verification, beta milestones and release criteria |

## Sponsors

**Fully funded by Layeron.**

## License

SurfacePHP is licensed under [MIT](LICENSE). Bundled dependencies retain their own licenses.
