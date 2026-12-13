"""Stage a private Composer path repository in a freshly built desktop SDK."""
import argparse
import json
from pathlib import Path
import re
import shutil
import subprocess
import tempfile


ROOT = Path(__file__).resolve().parents[1]


def stage(sdk, target):
    if not (sdk / "sdk-version").is_file():
        raise ValueError(f"Missing SDK: {sdk}")
    template = sdk / "templates/composer.json"
    project = json.loads(template.read_text())
    # The runtime provides the SDK autoloader, not a second installation in vendor.
    project["provide"] = {"surfacephp/surface": (sdk / "sdk-version").read_text().strip()}
    project["repositories"] = [{"type": "path", "url": ".surface/packages/*",
                                "options": {"symlink": False}}]
    go_path = ROOT / "apps/surface-go"
    go_commit = subprocess.check_output(["git", "rev-parse", "HEAD:apps/surface-go"], cwd=ROOT, text=True).strip()
    go = json.loads(subprocess.check_output(["git", "show", f"{go_commit}:composer.json"], cwd=go_path))
    versions = {key: value for key, value in go["require"].items() if key.startswith("surfacephp/")}
    pinned = subprocess.check_output(["git", "ls-tree", "HEAD:plugins"], cwd=ROOT, text=True)
    commits = {line.split("\t")[1]: line.split()[2] for line in pinned.splitlines()
               if line.startswith("160000 commit ")}
    if not commits or {"surfacephp/" + slug for slug in commits} != versions.keys():
        raise ValueError("The SDK and Surface Go plugin lists differ")
    platform, arch = target.split("-")
    if target == "macos-x64":
        arch = "x86_64"
    native = {"linux": ("linux", "libsurface_plugin_", ".so"),
              "windows": (f"windows/{arch}", "surface_plugin_", ".dll"),
              "macos": (f"macos/{arch}", "libsurface_plugin_", ".dylib")}
    cache, prefix, suffix = native[platform]
    with tempfile.TemporaryDirectory(dir=sdk) as tmp:
        packages = Path(tmp) / "packages"
        for slug, commit in commits.items():
            path = ROOT / "plugins" / slug
            name = "surfacephp/" + slug
            if not (path / "composer.json").is_file():
                raise ValueError(f"Missing {name}; initialize private submodules first")
            if subprocess.check_output(["git", "rev-parse", "HEAD"], cwd=path, text=True).strip() != commit:
                raise ValueError(f"{name} is not at the pinned commit")
            version = versions[name]
            if not re.fullmatch(r"\d+\.\d+\.\d+", version):
                raise ValueError(f"Expected an exact preview version for {name}")
            # Only copy tracked runtime sources, never a contributor's vendor, build or test files.
            files = subprocess.check_output(
                ["git", "ls-files", "-z", "--", "composer.json", "LICENSE", "README.md", "src", "android"],
                cwd=path, text=True).split("\0")
            if subprocess.run(["git", "diff", "--quiet", "HEAD"], cwd=path).returncode:
                raise ValueError(f"Uncommitted package changes in {name}")
            for relative in filter(None, files):
                source = path / relative
                if source.is_symlink() or not source.resolve().is_relative_to(path.resolve()):
                    raise ValueError(f"Unsafe package file: {source}")
                destination = packages / slug / relative
                destination.parent.mkdir(parents=True, exist_ok=True)
                shutil.copyfile(source, destination)
            manifest = packages / slug / "composer.json"
            data = json.loads(manifest.read_text())
            if data["name"] != name or not (manifest.parent / "LICENSE").is_file():
                raise ValueError(f"Invalid package identity or license: {name}")
            plugin = data["extra"]["surfacephp"].get("plugin")
            # Windows also has documentation-only directories for unsupported plugins.
            native_path = path / "native" / platform
            implemented = (native_path / "Cargo.toml").is_file() if platform == "windows" else native_path.is_dir()
            if plugin and (slug == "device" or implemented):
                library = sdk / "plugins" / cache / f"{prefix}{plugin}{suffix}"
                if not library.is_file():
                    raise ValueError(f"Build native plugins before packaging: missing {library}")
            data["version"] = version
            data["extra"]["surfacephp"]["revision"] = commit
            manifest.write_text(json.dumps(data, indent=4) + "\n")
        packages.rename(sdk / "packages")
    template.write_text(json.dumps(project, indent=4) + "\n")
    print(f"Staged {len(commits)} private Composer packages for {target}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("sdk", type=Path)
    parser.add_argument("target", choices=["linux-x64", "windows-x64", "macos-arm64", "macos-x64"])
    args = parser.parse_args()
    stage(args.sdk.resolve(), args.target)
