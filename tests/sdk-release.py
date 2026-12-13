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
    assert len(services) == len(set(services)) == 178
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
        update("--rollback")
        assert marker.exists() and (sdk / "sdk-version").read_text().strip() == "0.0.0"
        print(f"{target}: ZIP upgrade, native catalog, CLI and rollback passed")


if __name__ == "__main__":
    main()
