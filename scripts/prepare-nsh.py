#!/usr/bin/env python3
"""Prepare pinned NSH overlays without changing Cargo's checkout or lockfile."""

import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import tomllib


ROOT = Path(__file__).resolve().parents[1]
REVISION = "24aaed6cad66d4456cbaae5145694dd9c1aafae0"
REPOSITORY = "https://github.com/longbridge/nsh"
PATCHES = [ROOT / "platform/linux" / name for name in (
    "nsh-gpu-window-clock.patch", "nsh-initial-appearance.patch", "nsh-software-rendering.patch",
)]


def standalone_manifest(source):
    workspace = tomllib.loads((source.parent.parent / "Cargo.toml").read_text(encoding="utf-8"))["workspace"]
    text = (source / "Cargo.toml").read_text(encoding="utf-8")
    text = re.sub(
        r"^([\w-]+)\.workspace = true$",
        lambda match: f"{match[1]} = {json.dumps(workspace['package'][match[1]])}"
        if match[1] in workspace["package"] else match[0],
        text, flags=re.M,
    )
    text = text.replace("[lints]\nworkspace = true\n", "")
    # nsh-core's shader tests depend on the same crate by path. Preserve
    # the git source identity when detaching it from the NSH workspace.
    text = text.replace('nsh-core = { path = ".",',
                        f'nsh-core = {{ git = "{REPOSITORY}", rev = "{REVISION}",')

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
            rf"^{re.escape(name)}\s*=\s*\{{ workspace = true(?P<extra>[^}}]*)\}}$"
            rf"|^{re.escape(name)}\.workspace = true$",
            replace, text, flags=re.M,
        )
    if re.search(r"workspace\s*=\s*true", text):
        raise RuntimeError("Unexpected inherited field in the pinned NSH manifest")
    tomllib.loads(text)
    return text


def overlay(package_name, excluded=()):
    linux = package_name == "nsh-platform-linux"
    changes = b"".join(p.read_bytes() for p in PATCHES) if linux else json.dumps(excluded).encode()
    digest = hashlib.sha256(changes + Path(__file__).read_bytes()).hexdigest()[:16]
    destination = ROOT / ".surface" / f"{package_name}-{REVISION[:7]}-{digest}"
    if not (destination / ".ready").is_file():
        host = next(line.split(": ", 1)[1] for line in subprocess.check_output(
            ["rustc", "-vV"], text=True
        ).splitlines() if line.startswith("host: "))
        metadata = json.loads(subprocess.check_output(
            ["cargo", "metadata", "--locked", "--format-version", "1", "--filter-platform", host],
            cwd=ROOT, encoding="utf-8",
        ))
        package = next(
            package for package in metadata["packages"]
            if package["name"] == package_name
            and (package["source"] or "").endswith("#" + REVISION)
        )
        source = Path(package["manifest_path"]).parent
        revision = subprocess.check_output(["git", "-C", str(source), "rev-parse", "HEAD"], text=True).strip()
        if revision != REVISION:
            raise RuntimeError("NSH source does not match SurfacePHP's pinned revision")
        destination.parent.mkdir(parents=True, exist_ok=True)
        with tempfile.TemporaryDirectory(prefix=package_name + "-", dir=destination.parent) as temporary:
            stage = Path(temporary) / "crate"
            shutil.copytree(source, stage)
            (stage / "Cargo.toml").write_text(standalone_manifest(source), encoding="utf-8")
            if linux:
                for patch in PATCHES:
                    subprocess.run(["patch", "--batch", "-p1", "-i", str(patch)],
                                   cwd=stage, check=True, stdout=subprocess.DEVNULL)
            else:
                # NSH 0.9 registers these Rust modules without feature flags.
                # Drop only their scripting adapters, not UI platform primitives.
                registry = stage / "src/runtime/mod.rs"
                text = registry.read_text(encoding="utf-8")
                for module in excluded:
                    for line in (f"mod {module};", f"            .module::<{module}::{module.title()}>()"):
                        if text.splitlines().count(line) != 1:
                            raise RuntimeError(f"Unexpected NSH registry for {module}")
                        text = text.replace(line + "\n", "")
                registry.write_text(text, encoding="utf-8")
            (stage / ".ready").touch()
            try:
                stage.rename(destination)
            except FileExistsError:
                if not (destination / ".ready").is_file():
                    raise
    return str(destination)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--linux", action="store_true")
    parser.add_argument("--features", default="full")
    options = parser.parse_args()
    enabled = set(options.features.split(","))
    paths = [overlay("nsh-platform-linux")] if options.linux else []
    if "full" not in enabled:
        excluded = [module for module in ("clipboard", "haptics", "notifications", "picker")
                    if ("files" if module == "picker" else module) not in enabled]
        if excluded:
            paths.append(overlay("nsh-core", excluded))
    print(json.dumps(paths))


if __name__ == "__main__":
    main()
