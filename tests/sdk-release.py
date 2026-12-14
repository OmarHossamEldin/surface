"""Exercise the packaged updater and CLI on the current desktop target."""

import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile


def verify_catalog(catalog):
    services = catalog["services"]
    assert len(services) == len(set(services)) == 187
    assert {"Screen.keepAwake", "Screen.navigationBar", "Screen.immersive", "Screen.brightness",
            "Screen.gestureExclusion", "Screen.pictureInPicture", "Screen.preventScreenshots",
            "Screen.privacyShield", "Screen.homeIndicatorAutoHidden"} <= set(services)
    for group, field, expected, total in (
        ("components", "methods", 118, 120),
        ("classes", "members", 50, 212),
        ("modules", "functions", 35, 211),
    ):
        entries = catalog[group]
        assert len(entries) == len({entry["name"] for entry in entries}) == expected, group
        assert sum(len(entry[field]) for entry in entries) == total, field
        for entry in entries:
            members = entry[field]
            keys = {(m.get("kind"), m["name"]) for m in members}
            assert len(keys) == len(members), entry["name"]
            for member in members:
                if group == "modules":
                    assert member["dispatchable"] is True, (entry["name"], member["name"])
    names = {component["name"] for component in catalog["components"]}
    assert {"NavStack", "NavPage", "Dialog", "List"} <= names
    assert not names & {"Stack", "Screen", "Modal", "VirtualList"}
    assert sum(p["kind"] == "renderer" for c in catalog["components"] for p in c["props"]) == 39


def verify_offline_plugins(cli, sdk, system):
    project = sdk.parent / "offline project"
    subprocess.run([cli, "new", project], check=True)
    env = {**os.environ, "COMPOSER_DISABLE_NETWORK": "1",
           "COMPOSER_HOME": str(sdk.parent / "empty composer home")}
    env.pop("SURFACE_PLUGIN_CACHE", None)
    # Install from the relocated SDK only, with no fallback to Packagist.
    manifest = project / "composer.json"
    data = json.loads(manifest.read_text())
    data["repositories"].append({"packagist.org": False})
    manifest.write_text(json.dumps(data))
    composer = shutil.which("composer")
    assert composer, "Composer is required to test the private plugin catalog"
    subprocess.run([composer, "require", "surfacephp/device", "--no-plugins", "--no-scripts",
                    "--no-interaction", "--no-audit"], cwd=project, env=env, check=True, timeout=60)
    assert not (project / "vendor/surfacephp/device").is_symlink()
    lock = json.loads((project / "composer.lock").read_text())
    assert lock["packages"][0]["dist"]["url"].replace("\\", "/").endswith(".surface/packages/device")
    assert not Path(lock["packages"][0]["dist"]["url"]).is_absolute()
    (project / "app.php").write_text(r"""<?php
require getenv('SURFACE_AUTOLOAD');
require __DIR__.'/vendor/autoload.php';
$info = Surface\Device\Device::info();
Surface\App::run(new Surface\Text('device', 'Device plugin: '.$info['platform']));
""")
    result = subprocess.check_output([cli, "check", project], env=env, timeout=60)
    assert b"Device plugin:" in result, result
    out = sdk.parent / ("Device.app" if system == "macos" else "Device")
    subprocess.run([cli, "build", project, out], env=env, check=True, timeout=90)
    libraries = [f.name for f in out.rglob("*surface_plugin_*") if f.is_file()]
    assert libraries == [{"linux": "libsurface_plugin_device.so", "macos": "libsurface_plugin_device.dylib",
                          "windows": "surface_plugin_device.dll"}[system]], libraries
    assert not list(out.rglob(".surface")), "Private catalog leaked into the standalone app"
    # Resolve every pinned dependency from a relocated checkout with an empty vendor.
    shutil.rmtree(project / "vendor")
    project = project.rename(project.with_name("relocated"))
    subprocess.run([composer, "install", "--no-plugins", "--no-scripts", "--no-interaction"],
                   cwd=project, env=env, check=True, timeout=60)
    assert (project / "vendor/surfacephp/device/src/Device.php").is_file()
    packages = sorted((project / ".surface/packages").glob("*/composer.json"))
    requirements = [json.loads(path.read_text())["name"] for path in packages]
    assert len(set(requirements)) == 33
    subprocess.run([composer, "require", *requirements, "--no-plugins", "--no-scripts",
                    "--no-interaction", "--no-audit", "--quiet"], cwd=project, env=env, check=True, timeout=90)
    installed = json.loads((project / "vendor/composer/installed.json").read_text())["packages"]
    assert {p["name"] for p in installed} == set(requirements)
    print("Offline Device install, dispatch and selective packaging passed")


def main():
    source, release = (Path(arg).resolve() for arg in sys.argv[1:])
    index = release / "release-index.json"
    entry, = json.loads(index.read_text())["releases"]
    system = {"linux": "linux", "darwin": "macos", "win32": "windows"}[sys.platform]
    target, = [key for key in entry["artifacts"] if key.startswith(system + "-")]
    artifact = entry["artifacts"][target]
    version = (source / "sdk-version").read_text().strip()
    assert entry["version"] == version
    assert (release / f"install-{target}.txt").read_text().split() == [version, artifact["sha256"]]

    with tempfile.TemporaryDirectory() as tmp:
        sdk = Path(tmp) / "previous sdk"
        shutil.copytree(source, sdk)
        # Simulate an older install, using the actual packaged updater.
        (sdk / "sdk-version").write_text("0.0.0\n")
        marker = sdk / "previous-install"
        marker.touch()
        env = {**os.environ, "SURFACE_RELEASE_INDEX": index.as_uri()}

        def update(action):
            subprocess.run([sys.executable, sdk / "update-sdk.py", "--sdk", sdk, action],
                           check=True, env=env)

        update("--check")
        assert marker.exists() and (sdk / "sdk-version").read_text().strip() == "0.0.0"
        update(version)
        assert not marker.exists() and (sdk / "sdk-version").read_text().strip() == version
        cli = sdk / ("surface.cmd" if os.name == "nt" else "surface")
        catalog = json.loads(subprocess.check_output([cli, "--nsh-api"], timeout=60))
        verify_catalog(catalog)
        subprocess.run([cli, "check", "templates"], check=True, timeout=60)
        # Exercise the installed archive away from the checkout. The default
        # app should use the small runner without a Cargo rebuild.
        bundle = Path(tmp) / ("Minimal.app" if system == "macos" else "Minimal")
        subprocess.run([cli, "build", sdk / "templates", bundle], check=True, timeout=90)
        runner = bundle / {"windows": "app.exe", "linux": "surface.bin",
                           "macos": "Contents/MacOS/surface.bin"}[system]
        core = sdk / ("surface-core.exe" if system == "windows" else "surface-core.bin")
        assert core.is_file() and runner.is_file()
        if system == "macos":
            # Re-signing an application may change its signature.
            subprocess.run(["codesign", "--verify", "--deep", "--strict", bundle], check=True)
            assert runner.stat().st_size < (sdk / "Surface.app/Contents/MacOS/surface.bin").stat().st_size
        else:
            import filecmp
            assert filecmp.cmp(core, runner, shallow=False)
        if (source / "packages").is_dir():
            assert len(list((sdk / "packages").glob("*/composer.json"))) == 33
            verify_offline_plugins(cli, sdk, system)
        update("--rollback")
        assert marker.exists() and (sdk / "sdk-version").read_text().strip() == "0.0.0"
        print(f"{target}: ZIP upgrade, native catalog, CLI and rollback passed")


if __name__ == "__main__":
    main()
