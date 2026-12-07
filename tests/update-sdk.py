#!/usr/bin/env python3
"""Exercise the updater against disposable SDKs and a local release index."""

import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tarfile
import tempfile


ROOT = Path(__file__).resolve().parents[1]


def main():
    with tempfile.TemporaryDirectory() as directory:
        work = Path(directory)
        sdk = work / "sdk"

        def layout(path, version):
            path.mkdir()
            for name in ("surface", "surface.bin", "sdk-version"):
                (path / name).write_text(version + "\n")

        layout(sdk, "0.8.1")
        releases = []
        for version in ("0.9.9", "1.0.0"):
            folder = work / version
            layout(folder, version)
            archive = work / f"{version}.tar.gz"
            with tarfile.open(archive, "w:gz") as package:
                package.add(folder, arcname="sdk")
            releases.append({
                "version": version,
                "artifacts": {"linux-x64": {
                    "url": archive.name,
                    "sha256": hashlib.sha256(archive.read_bytes()).hexdigest(),
                }},
            })
        index = work / "releases.json"
        index.write_text(json.dumps({"schema": 1, "releases": releases}))
        env = {**os.environ, "SURFACE_RELEASE_INDEX": str(index)}

        def update(*args, check=True):
            return subprocess.run([sys.executable, str(ROOT / "scripts/update-sdk.py"),
                                   "--sdk", str(sdk), *args], env=env, check=check)

        def installed():
            return (sdk / "sdk-version").read_text().strip()

        update("--check")
        assert installed() == "0.8.1"
        update("0.9.9")
        assert installed() == "0.9.9"
        update()
        assert installed() == "1.0.0"
        update("--rollback")
        assert installed() == "0.9.9"
        releases[1]["artifacts"]["linux-x64"]["sha256"] = "0" * 64
        index.write_text(json.dumps({"schema": 1, "releases": releases}))
        assert update("1.0.0", check=False).returncode != 0
        assert installed() == "0.9.9"
        print("SDK update, version selection, rollback and checksum validation passed")


if __name__ == "__main__":
    main()
