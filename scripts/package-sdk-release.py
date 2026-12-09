#!/usr/bin/env python3
"""Create an installer-compatible archive and manifest for one SDK target."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import zipfile


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("sdk", type=Path)
    parser.add_argument("target", choices=("linux-x64", "linux-arm64", "macos-x64",
                                           "macos-arm64", "windows-x64", "windows-arm64"))
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    version = (args.sdk / "sdk-version").read_text().strip()
    args.output.mkdir(parents=True, exist_ok=True)
    archive = args.output / f"surface-sdk-{args.target}.zip"
    with zipfile.ZipFile(archive, "w", zipfile.ZIP_DEFLATED) as package:
        for path in sorted(args.sdk.rglob("*")):
            if path.is_symlink():
                raise ValueError(f"Unexpected SDK symlink: {path}")
            if path.is_file():
                package.write(path, path.relative_to(args.sdk))
    with archive.open("rb") as stream:
        digest = hashlib.file_digest(stream, "sha256").hexdigest()
    (args.output / f"install-{args.target}.txt").write_text(f"{version} {digest}\n")
    index = {"schema": 1, "releases": [{"version": version, "artifacts": {
        args.target: {"url": archive.name, "sha256": digest},
    }}]}
    (args.output / "release-index.json").write_text(json.dumps(index, indent=2) + "\n")
    shutil.copy2(Path(__file__).resolve().parents[1] / "installer/install.sh", args.output)


if __name__ == "__main__":
    main()
