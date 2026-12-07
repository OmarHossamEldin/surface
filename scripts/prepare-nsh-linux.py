#!/usr/bin/env python3
"""Prepare a pinned NSH Linux overlay without changing Cargo's checkout or lockfile."""

import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import tomllib


ROOT = Path(__file__).resolve().parents[1]
REVISION = "98b97b1cca7ee1a316e22747458d11c112b44c47"
REPOSITORY = "https://github.com/longbridge/nsh"
PATCH = ROOT / "platform/linux/nsh-gpu-window-clock.patch"


def standalone_manifest(source):
    workspace = tomllib.loads((source.parent.parent / "Cargo.toml").read_text())["workspace"]
    text = (source / "Cargo.toml").read_text()
    text = re.sub(
        r"^([\w-]+)\.workspace = true$",
        lambda match: f"{match[1]} = {json.dumps(workspace['package'][match[1]])}"
        if match[1] in workspace["package"] else match[0],
        text, flags=re.M,
    )
    text = text.replace("[lints]\nworkspace = true\n", "")

    for name, inherited in workspace["dependencies"].items():
        def replace(match):
            spec = {"version": inherited} if isinstance(inherited, str) else dict(inherited)
            if "path" in spec:
                del spec["path"]
                spec.update(git=REPOSITORY, rev=REVISION)
            extra = match.group("extra")
            if extra and extra.strip():
                fields = tomllib.loads("x = {" + extra.lstrip(",").strip() + "}")["x"]
                if "features" in fields and "features" in spec:
                    fields["features"] = list(dict.fromkeys(spec["features"] + fields["features"]))
                spec.update(fields)
            return name + " = { " + ", ".join(
                f"{key} = {json.dumps(value)}" for key, value in spec.items()
            ) + " }"

        text = re.sub(
            rf"^{re.escape(name)}\s*=\s*\{{ workspace = true(?P<extra>.*?)\}}$"
            rf"|^{re.escape(name)}\.workspace = true$",
            replace, text, flags=re.M,
        )
    if re.search(r"workspace\s*=\s*true", text):
        raise RuntimeError("Unexpected inherited field in the pinned NSH manifest")
    tomllib.loads(text)
    return text


def main():
    digest = hashlib.sha256(PATCH.read_bytes() + Path(__file__).read_bytes()).hexdigest()[:16]
    destination = ROOT / ".surface" / f"nsh-linux-{REVISION[:7]}-{digest}"
    if not (destination / ".ready").is_file():
        host = next(line.split(": ", 1)[1] for line in subprocess.check_output(
            ["rustc", "-vV"], text=True
        ).splitlines() if line.startswith("host: "))
        metadata = json.loads(subprocess.check_output(
            ["cargo", "metadata", "--locked", "--format-version", "1", "--filter-platform", host],
            cwd=ROOT, text=True,
        ))
        package = next(
            package for package in metadata["packages"]
            if package["name"] == "nsh-platform-linux"
            and (package["source"] or "").endswith("#" + REVISION)
        )
        source = Path(package["manifest_path"]).parent
        revision = subprocess.check_output(["git", "-C", str(source), "rev-parse", "HEAD"], text=True).strip()
        if revision != REVISION:
            raise RuntimeError("NSH source does not match SurfacePHP's pinned revision")
        destination.parent.mkdir(parents=True, exist_ok=True)
        with tempfile.TemporaryDirectory(prefix="nsh-linux-", dir=destination.parent) as temporary:
            stage = Path(temporary) / "crate"
            shutil.copytree(source, stage)
            (stage / "Cargo.toml").write_text(standalone_manifest(source))
            subprocess.run(["patch", "--batch", "-p1", "-i", str(PATCH)],
                           cwd=stage, check=True, stdout=subprocess.DEVNULL)
            (stage / ".ready").touch()
            try:
                stage.rename(destination)
            except FileExistsError:
                if not (destination / ".ready").is_file():
                    raise
    print(json.dumps([str(destination)]))


if __name__ == "__main__":
    main()
