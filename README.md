<p align="center">
  <img src="resources/branding/logo-banner.png" alt="SurfacePHP" width="100%">
</p>

<p align="center">
  <strong>Build desktop and mobile apps in plain PHP or with your favorite framework.</strong>
</p>

<p align="center">
  <a href="https://github.com/SurfacePHP/surface/releases/tag/v0.1.1"><img alt="Private preview 0.1.1" src="https://img.shields.io/badge/preview-0.1.1-444950?style=flat-square&amp;logo=github"></a>
  <img alt="PHP 8.4.1+" src="https://img.shields.io/badge/PHP-8.4.1%2B-777BB4?style=flat-square&amp;logo=php&amp;logoColor=white">
  <a href="docs/plugins.md"><img alt="33 official plugins" src="https://img.shields.io/badge/plugins-33-14765e?style=flat-square"></a>
  <a href="LICENSE"><img alt="MIT license" src="https://img.shields.io/badge/license-MIT-444950?style=flat-square"></a>
  <a href="#sponsors"><img alt="Sponsor: Layeron" src="https://img.shields.io/badge/Sponsor-Layeron-25272b?style=flat-square&amp;logo=githubsponsors&amp;logoColor=ff91c1"></a>
</p>

<p align="center">
  <a href="#installation">Installation</a> ·
  <a href="docs/wiki/Getting-Started.md">Quick start</a> ·
  <a href="#surface-go">Surface Go</a> ·
  <a href="docs/wiki/Home.md">Wiki</a> ·
  <a href="docs/wiki/Roadmap.md">Roadmap</a>
</p>

## Installation

Private preview · Run `gh auth login` with repository access. Use Git Bash on Windows.

**Composer global** · PHP 8.4.1+ · SDK installs on first use

```sh
gh auth setup-git
composer global config repositories.surfacephp git https://github.com/SurfacePHP/surface.git
composer global require surfacephp/surface:dev-main
export PATH="$(composer global config bin-dir --absolute):$PATH"
surface --version
```

**Or curl** · No PHP or Composer required

```sh
curl -fsSL "$(gh api repos/SurfacePHP/surface/contents/installer/install.sh -q .download_url)" | sh -s -- --private
```

[Linux x64](https://github.com/SurfacePHP/surface/releases/download/v0.1.1/surface-sdk-linux-x64.zip) · [macOS ARM64](https://github.com/SurfacePHP/surface/releases/download/v0.1.1/surface-sdk-macos-arm64.zip) · [Windows x64](https://github.com/SurfacePHP/surface/releases/download/v0.1.1/surface-sdk-windows-x64.zip)

![PHP projects to desktop and mobile through SurfacePHP](resources/branding/modes.png)

## Surface Go

[Download Android APK](https://github.com/SurfacePHP/go/releases/download/v0.1.1/surface-go-0.1.1.apk) · [Pair your device](docs/wiki/Surface-Go.md)

![Preview native PHP apps on Android with live reload](resources/branding/preview.png)

## Sponsors

**Fully funded by Layeron.** · [Become a sponsor](https://github.com/SurfacePHP/surface/issues/new?title=Sponsorship%20inquiry&body=I%27d%20like%20to%20sponsor%20SurfacePHP.%20How%20can%20we%20get%20started%3F)
