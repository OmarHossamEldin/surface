"""Discover installed Composer plugins and stage their native binaries."""
import json
import os
import pathlib
import re
import shutil
import sys


def discover(project):
    if not project:
        return {}
    metadata = pathlib.Path(project) / "vendor/composer/installed.json"
    if not metadata.exists():
        return {}
    installed = json.loads(metadata.read_text())
    if not isinstance(installed, dict) or not isinstance(installed.get("packages"), list):
        raise ValueError(f"Expected Composer 2 installed.json: {metadata}")
    plugins = {}
    for package in installed["packages"]:
        extra = package.get("extra", {})
        surface = extra.get("surfacephp", {}) if isinstance(extra, dict) else {}
        if not isinstance(surface, dict) or "plugin" not in surface:
            continue
        plugin = surface["plugin"]
        abi = surface.get("abi", 1)
        if type(abi) is not int or abi != 1:
            raise ValueError(f"Unsupported native plugin ABI for {plugin!r}: {abi!r}")
        if not isinstance(plugin, str) or not re.fullmatch(r"[a-z][a-z0-9_]{0,63}", plugin):
            raise ValueError(f"Invalid SurfacePHP plugin id: {plugin!r}")
        if plugin in plugins:
            raise ValueError(f"Duplicate SurfacePHP plugin id: {plugin}")
        android = surface.get("android")
        if "android" in surface:
            if not isinstance(android, dict):
                raise ValueError(f"Invalid Android metadata for plugin '{plugin}'")
            cls = android.get("class")
            if not isinstance(cls, str) or not re.fullmatch(r"(?:[A-Za-z_$][\w$]*\.)+[A-Za-z_$][\w$]*", cls, re.ASCII):
                raise ValueError(f"Invalid Android class for plugin '{plugin}': {cls!r}")
            name = package.get("name")
            if not isinstance(name, str) or not re.fullmatch(r"[a-z0-9]+(?:[_.-][a-z0-9]+)*/[a-z0-9]+(?:[_.-][a-z0-9]+)*", name):
                raise ValueError(f"Invalid Composer package name for plugin '{plugin}'")
            vendor = metadata.parent.parent.resolve()
            install = package.get("install-path", f"../{name}")
            if not isinstance(install, str) or pathlib.Path(install).is_absolute():
                raise ValueError(f"Invalid install path for plugin '{plugin}'")
            package_dir = (metadata.parent / install).resolve()
            if not package_dir.is_relative_to(vendor) or package_dir == vendor:
                raise ValueError(f"Plugin '{plugin}' must be installed inside vendor")
            sources = android.get("sources")
            if not isinstance(sources, str) or not sources or "\\" in sources or pathlib.Path(sources).is_absolute() or ".." in pathlib.Path(sources).parts:
                raise ValueError(f"Invalid Android sources path for plugin '{plugin}'")
            source_dir = (package_dir / sources).resolve()
            if not source_dir.is_relative_to(package_dir) or not source_dir.is_dir():
                raise ValueError(f"Missing or unsafe Android sources for plugin '{plugin}': {source_dir}")
            files = sorted(source_dir.rglob("*.java"))
            if not files or any(not file.is_file() or file.is_symlink() or not file.resolve().is_relative_to(source_dir) for file in files):
                raise ValueError(f"Missing or unsafe Java files for plugin '{plugin}'")
            permissions = android.get("permissions", [])
            if not isinstance(permissions, list) or any(not isinstance(p, str) or not re.fullmatch(r"android\.permission\.[A-Z][A-Z0-9_]*", p) for p in permissions):
                raise ValueError(f"Invalid Android permissions for plugin '{plugin}'")
            features = android.get("features", [])
            if not isinstance(features, list):
                raise ValueError(f"Invalid Android features for plugin '{plugin}'")
            normalized_features = {}
            for feature in features:
                if isinstance(feature, str):
                    feature = {"name": feature, "required": False}
                if not isinstance(feature, dict) or not isinstance(feature.get("name"), str) or not re.fullmatch(r"android\.(?:hardware|software)\.[a-zA-Z0-9_.]+", feature["name"]) or not isinstance(feature.get("required", False), bool):
                    raise ValueError(f"Invalid Android feature for plugin '{plugin}': {feature!r}")
                normalized_features[feature["name"]] = feature.get("required", False)
            libraries = android.get("libraries", [])
            if not isinstance(libraries, list) or any(lib != "zxing-core" for lib in libraries):
                raise ValueError(f"Unsupported Android libraries for plugin '{plugin}'")
            android = {"class": cls, "sources": source_dir, "files": files, "libraries": libraries,
                       "permissions": permissions, "features": normalized_features}
        plugins[plugin] = android
    return dict(sorted(plugins.items()))


def stage(project, platform, destination, fallback):
    if platform not in ("linux", "android/arm64-v8a", "android/x86_64", "windows/x64", "macos/arm64", "macos/x86_64"):
        raise ValueError(f"Unsupported plugin platform: {platform}")
    destination = pathlib.Path(destination)
    destination.mkdir(parents=True, exist_ok=True)
    override = os.environ.get("SURFACE_PLUGIN_CACHE")
    caches = [pathlib.Path(override)] if override else (
        ([pathlib.Path(project) / ".surface/plugins"] if project else [])
        + [pathlib.Path(fallback)]
    )
    for plugin, android in discover(project).items():
        if platform.startswith("windows/"):
            name = f"surface_plugin_{plugin}.dll"
        elif platform.startswith("macos/"):
            name = f"libsurface_plugin_{plugin}.dylib"
        else:
            name = f"libsurface_plugin_{plugin}.so"
        candidates = [cache / platform / name for cache in caches]
        source = next((path for path in candidates if path.is_file()), None)
        if source is None:
            if android is not None:
                if platform.startswith("android/"):
                    continue
                raise ValueError(f"SurfacePHP plugin '{plugin}' has no native binary installed for {platform}")
            raise ValueError(f"Missing binary for SurfacePHP plugin '{plugin}': "
                             + " or ".join(map(str, candidates))
                             + " (set SURFACE_PLUGIN_CACHE or build the plugin)")
        if source.resolve().parent != source.parent.resolve():
            raise ValueError(f"Plugin binary is outside its cache directory: {source}")
        shutil.copy2(source, destination / name)


if __name__ == "__main__":
    try:
        stage(*sys.argv[1:])
    except (ValueError, OSError, TypeError, AttributeError) as error:
        sys.exit(f"surface: {error}")
