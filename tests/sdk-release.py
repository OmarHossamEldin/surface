"""Exercise the packaged updater and CLI on the current desktop target."""

import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile


def main():
    source, release = (Path(arg).resolve() for arg in sys.argv[1:])
    index = release / "release-index.json"
    entry, = json.loads(index.read_text())["releases"]
    (target, artifact), = entry["artifacts"].items()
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
        names = {component["name"] for component in catalog["components"]}
        assert {"NavStack", "NavPage", "Dialog", "List"} <= names
        assert not names & {"Stack", "Screen", "Modal", "VirtualList"}
        subprocess.run([cli, "check", "templates"], check=True, timeout=60)
        update("--rollback")
        assert marker.exists() and (sdk / "sdk-version").read_text().strip() == "0.0.0"
        print(f"{target}: ZIP upgrade, native catalog, CLI and rollback passed")


if __name__ == "__main__":
    main()
