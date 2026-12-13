"""Combine verified desktop Actions artifacts from the same SDK revision."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import zipfile


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("version")
    parser.add_argument("artifacts", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    targets = {"linux-sdk": "linux-x64", "windows-sdk": "windows-x64",
               "macos-native-smoke": "macos-arm64"}
    files = []
    entries = {}
    catalog = None
    installer = args.artifacts / "linux-sdk/release/install.sh"
    for job, target in targets.items():
        path = args.artifacts / job / "release"
        archive = path / f"surface-sdk-{target}.zip"
        manifest = path / f"install-{target}.txt"
        with archive.open("rb") as stream:
            digest = hashlib.file_digest(stream, "sha256").hexdigest()
        entry = {"url": archive.name, "sha256": digest}
        expected = {"version": args.version, "artifacts": {target: entry}}
        if json.loads((path / "release-index.json").read_text()) != {"schema": 1, "releases": [expected]}:
            raise ValueError(f"{target}: inconsistent release index or ZIP checksum")
        if manifest.read_text().split() != [args.version, digest]:
            raise ValueError(f"{target}: inconsistent installer manifest")
        if installer.read_text() != (path / "install.sh").read_text():
            raise ValueError(f"{target}: inconsistent installer")
        with zipfile.ZipFile(archive) as sdk:
            if sdk.read("sdk-version").decode().strip() != args.version or sdk.testzip() is not None:
                raise ValueError(f"{target}: invalid SDK archive")
            packages = {name: json.loads(sdk.read(name)) for name in sdk.namelist()
                        if name.startswith("packages/") and name.endswith("/composer.json")}
            if catalog is not None and packages != catalog:
                raise ValueError(f"{target}: inconsistent offline plugin catalog")
            catalog = packages
        files.extend([archive, manifest])
        entries[target] = entry
    args.output.mkdir(parents=True)
    for file in [installer, *files]:
        shutil.copyfile(file, args.output / file.name)
    index = {"schema": 1, "releases": [{"version": args.version, "artifacts": entries}]}
    (args.output / "release-index.json").write_text(json.dumps(index, indent=2) + "\n")


if __name__ == "__main__":
    main()
