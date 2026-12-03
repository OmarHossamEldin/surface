# Linux Debian and RPM packages

Package a standalone Linux bundle for the current machine architecture:

```sh
bash platform/linux/deb-rpm/package.sh deb dist/my-app dist/my-app.deb com.example.app 1.0.0 "My App"
bash platform/linux/deb-rpm/package.sh rpm dist/my-app dist/my-app.rpm com.example.app 1.0.0 "My App"
```

The bundle is copied into `/opt/<app-id>`, with a launcher in `/usr/bin`
and a desktop entry in `/usr/share/applications`. The package name is the
lowercase app ID. RPM uses release `1` and represents hyphens in versions
as `~`. The RPM license is recorded as `Unknown` because the packaging
interface provides no license metadata.

The script requires `dpkg-deb` for Debian and `rpmbuild` for RPM.
They can be provided by the host, a build container, or locally extracted
distribution packages. Put the local binaries on `PATH`; for RPM, set
`RPM_CONFIGDIR` to the extracted RPM configuration directory and
`LD_LIBRARY_PATH` to any locally extracted dependencies as needed.
No package installation or elevated privileges are needed to build.

Inspect the artifacts using:

```sh
dpkg-deb -I dist/my-app.deb
dpkg-deb -c dist/my-app.deb
rpm -qip dist/my-app.rpm
rpm -qlp dist/my-app.rpm
```
