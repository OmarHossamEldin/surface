#!/usr/bin/env python3
"""Install a versioned SurfacePHP SDK from a trusted release index."""

import argparse
from contextlib import contextmanager
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import platform
import re
import shutil
import sys
import tarfile
import tempfile
from urllib.parse import urljoin, urlparse
from urllib.request import urlopen
import zipfile


VERSION = re.compile(r"(?:v)?(\d+)\.(\d+)\.(\d+)(?:-([0-9A-Za-z.-]+))?\Z")
MAX_INDEX = 1024 * 1024
MAX_ARCHIVE = 4 * 1024**3


def version(value):
    match = VERSION.fullmatch(value)
    if not match:
        raise ValueError(f"Invalid SurfacePHP version: {value}")
    return value.removeprefix("v")


def target():
    system = {"Linux": "linux", "Darwin": "macos", "Windows": "windows"}.get(platform.system())
    arch = {"x86_64": "x64", "amd64": "x64", "aarch64": "arm64", "arm64": "arm64"}.get(platform.machine().lower())
    if not system or not arch:
        raise ValueError("No SDK release target for this machine")
    return f"{system}-{arch}"


def open_url(url):
    parsed = urlparse(url)
    if parsed.scheme not in ("https", "file"):
        raise ValueError("Release URLs must use HTTPS or an explicitly configured local file")
    response = urlopen(url, timeout=60)
    if urlparse(response.geturl()).scheme != parsed.scheme:
        response.close()
        raise ValueError("Release URL redirected to an untrusted protocol")
    return response


def current_version(root):
    file = root / "sdk-version"
    return version(file.read_text().strip()) if file.is_file() else "0.1.0"


def release_index(root):
    configured = os.environ.get("SURFACE_RELEASE_INDEX")
    if not configured and (root / "release-index-url").is_file():
        configured = (root / "release-index-url").read_text().strip()
    if not configured:
        raise ValueError("No release channel configured. Set SURFACE_RELEASE_INDEX to the official release-index URL.")
    if not urlparse(configured).scheme:
        configured = Path(configured).resolve().as_uri()
    with open_url(configured) as response:
        data = response.read(MAX_INDEX + 1)
    if len(data) > MAX_INDEX:
        raise ValueError("Release index exceeds the size limit")
    index = json.loads(data)
    if index.get("schema") != 1 or not isinstance(index.get("releases"), list):
        raise ValueError("Unsupported release index")
    releases = {}
    for release in index["releases"]:
        name = version(release["version"])
        if name in releases:
            raise ValueError(f"Duplicate release version: {name}")
        releases[name] = release["artifacts"]
    return configured, releases


def stable_key(name):
    return tuple(map(int, name.split(".")))


def choose(releases, requested, machine):
    if requested:
        name = version(requested)
        if name not in releases or machine not in releases[name]:
            raise ValueError(f"SurfacePHP {name} is unavailable for {machine}")
    else:
        names = [name for name, artifacts in releases.items() if "-" not in name and machine in artifacts]
        if not names:
            raise ValueError(f"No stable SurfacePHP release for {machine}")
        name = max(names, key=stable_key)
    return name, releases[name][machine]


def download(url, expected, destination):
    if not re.fullmatch(r"[a-fA-F0-9]{64}", expected):
        raise ValueError("Release artifact has no valid SHA-256 checksum")
    digest = hashlib.sha256()
    size = 0
    with open_url(url) as response, destination.open("xb") as output:
        while chunk := response.read(1024 * 1024):
            size += len(chunk)
            if size > MAX_ARCHIVE:
                raise ValueError("SDK archive exceeds the size limit")
            output.write(chunk)
            digest.update(chunk)
    if digest.hexdigest() != expected.lower():
        raise ValueError("SDK archive SHA-256 mismatch")


def member_path(root, name):
    path = PurePosixPath(name)
    if path.is_absolute() or ".." in path.parts or "\\" in name or ":" in name:
        raise ValueError(f"Unsafe archive path: {name}")
    return root.joinpath(*path.parts)


def extract(archive, root):
    total = 0
    if zipfile.is_zipfile(archive):
        with zipfile.ZipFile(archive) as package:
            for member in package.infolist():
                mode = member.external_attr >> 16
                if mode & 0o170000 not in (0, 0o100000, 0o040000):
                    raise ValueError("SDK archive contains an unsupported file type")
                path = member_path(root, member.filename)
                if member.is_dir():
                    path.mkdir(parents=True, exist_ok=True)
                    continue
                total += member.file_size
                if total > MAX_ARCHIVE:
                    raise ValueError("Extracted SDK exceeds the size limit")
                path.parent.mkdir(parents=True, exist_ok=True)
                with package.open(member) as source, path.open("xb") as output:
                    shutil.copyfileobj(source, output)
                os.chmod(path, (mode & 0o755) or 0o644)
    else:
        with tarfile.open(archive, "r:*") as package:
            for member in package:
                path = member_path(root, member.name)
                if member.isdir():
                    path.mkdir(parents=True, exist_ok=True)
                elif member.isfile():
                    total += member.size
                    if total > MAX_ARCHIVE:
                        raise ValueError("Extracted SDK exceeds the size limit")
                    path.parent.mkdir(parents=True, exist_ok=True)
                    with package.extractfile(member) as source, path.open("xb") as output:
                        shutil.copyfileobj(source, output)
                    os.chmod(path, member.mode & 0o755)
                else:
                    raise ValueError("SDK archive contains links or special files")


def validate_sdk(root, expected=None):
    machine = target()
    launcher = "surface.cmd" if machine.startswith("windows-") else "surface"
    runtime = ("surface-native.exe" if machine.startswith("windows-") else
               "Surface.app/Contents/MacOS/surface.bin" if machine.startswith("macos-") else "surface.bin")
    if not (root / launcher).is_file() or not (root / runtime).is_file():
        raise ValueError("Archive is not a complete SDK for this platform")
    if expected is not None and (not (root / "sdk-version").is_file() or current_version(root) != expected):
        raise ValueError(f"Archive does not contain SDK version {expected}")


@contextmanager
def update_lock(root):
    lock = root.parent / f".{root.name}.update-lock"
    try:
        lock.mkdir()
    except FileExistsError:
        raise ValueError("Another SDK update is in progress")
    try:
        yield
    finally:
        lock.rmdir()


def replace_sdk(root, replacement, history):
    backup = root.parent / f".{root.name}.previous"
    displaced = history / "older"
    if backup.exists():
        if backup.is_symlink():
            raise ValueError("Previous SDK path is a symbolic link")
        validate_sdk(backup)
        backup.rename(displaced)
    try:
        root.rename(backup)
        try:
            replacement.rename(root)
        except OSError:
            backup.rename(root)
            raise
    except OSError:
        if displaced.exists():
            displaced.rename(backup)
        raise


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--sdk", type=Path, required=True)
    parser.add_argument("version", nargs="?")
    actions = parser.add_mutually_exclusive_group()
    actions.add_argument("--check", action="store_true")
    actions.add_argument("--rollback", action="store_true")
    args = parser.parse_args()
    root = args.sdk.resolve()
    os.chdir(root.parent)
    validate_sdk(root)
    installed = current_version(root)
    if args.rollback:
        if args.version:
            parser.error("--rollback does not accept a version")
        backup = root.parent / f".{root.name}.previous"
        with update_lock(root), tempfile.TemporaryDirectory(dir=root.parent) as directory:
            if backup.is_symlink() or not backup.is_dir():
                raise ValueError("No previous SDK version is available")
            validate_sdk(backup)
            restored = current_version(backup)
            replacement = Path(directory) / "restore"
            backup.rename(replacement)
            try:
                replace_sdk(root, replacement, Path(directory))
            except OSError:
                if replacement.exists():
                    replacement.rename(backup)
                raise
        print(f"SurfacePHP {installed} -> {restored}")
        return
    base, releases = release_index(root)
    name, artifact = choose(releases, args.version, target())
    print(f"Installed: {installed}; available: {name}")
    if args.check or name == installed:
        return
    if args.version is None and "-" not in installed and stable_key(name) < stable_key(installed):
        return
    with update_lock(root), tempfile.TemporaryDirectory(dir=root.parent) as directory:
        temporary = Path(directory)
        archive = temporary / "sdk.archive"
        url = urljoin(base, artifact["url"])
        if urlparse(base).scheme == "https" and urlparse(url).scheme != "https":
            raise ValueError("Remote release index must reference HTTPS artifacts")
        download(url, artifact["sha256"], archive)
        extracted = temporary / "extracted"
        extracted.mkdir()
        extract(archive, extracted)
        replacement = extracted
        if not (replacement / "sdk-version").is_file():
            entries = list(extracted.iterdir())
            if len(entries) == 1 and entries[0].is_dir():
                replacement = entries[0]
        validate_sdk(replacement, name)
        (replacement / "release-index-url").write_text(base + "\n")
        replace_sdk(root, replacement, temporary)
    print(f"Updated SurfacePHP to {name}. Use surface update --rollback to restore {installed}.")


if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, KeyError, TypeError, AttributeError, tarfile.TarError, zipfile.BadZipFile) as error:
        sys.exit(f"surface: {error}")
