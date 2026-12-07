# Linux packages

Build the SDK, then package a project using the unified CLI:

```sh
surface build my-app --platform linux --format appimage
surface build my-app --platform linux --format flatpak
surface build my-app --platform linux --format pacman
surface build my-app --platform linux --format deb
surface build my-app --platform linux --format rpm
```

Supply `SURFACE_APP_ID`, `SURFACE_APP_VERSION`, and `SURFACE_APP_LABEL`
to customize package metadata. Use a reverse-DNS application ID for
Flatpak. The corresponding packaging tool must be installed.

| Format | Tool |
| --- | --- |
| AppImage | appimagetool |
| Flatpak | flatpak and compatible installed runtime |
| Arch Linux | makepkg |
| Debian / Ubuntu | dpkg-deb |
| Fedora | rpmbuild |

See the [AppImage and Flatpak guide](../platform/linux/appimage-flatpak/README.md)
and [DEB and RPM guide](../platform/linux/deb-rpm/README.md).

Bundles include the NSH native runtime, PHP runtime, and only the
selected plugins. They are built for the host CPU architecture and system
library ABI. Packaging on Arch does not guarantee that the same binary
works on an older Debian or Fedora installation. Build on a compatible
target distribution before publishing packages for it.

Native NSH packages require GTK 4 and WebKitGTK 6.0 on the host.
Flatpak packages use the GNOME runtime. Distribution-specific package
execution tests must be repeated for the NSH migration.
