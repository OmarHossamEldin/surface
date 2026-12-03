"""Stage only native plugins declared by Composer's installed packages."""
import json
import os
import pathlib
import re
import shutil
import sys


def discover(project):
    if not project:
        return []
    metadata = pathlib.Path(project) / "vendor/composer/installed.json"
    if not metadata.exists():
        return []
    installed = json.loads(metadata.read_text())
    if not isinstance(installed, dict) or not isinstance(installed.get("packages"), list):
        raise ValueError(f"Expected Composer 2 installed.json: {metadata}")
    plugins = set()
    for package in installed["packages"]:
        extra = package.get("extra", {})
        surface = extra.get("surfacephp", {}) if isinstance(extra, dict) else {}
        if not isinstance(surface, dict) or "plugin" not in surface:
            continue
        plugin = surface["plugin"]
        if not isinstance(plugin, str) or not re.fullmatch(r"[a-z][a-z0-9_]{0,63}", plugin):
            raise ValueError(f"Invalid SurfacePHP plugin id: {plugin!r}")
        plugins.add(plugin)
    return sorted(plugins)


def stage(project, platform, destination, fallback):
    if platform not in ("linux", "android/arm64-v8a", "android/x86_64"):
        raise ValueError(f"Unsupported plugin platform: {platform}")
    destination = pathlib.Path(destination)
    destination.mkdir(parents=True, exist_ok=True)
    override = os.environ.get("SURFACE_PLUGIN_CACHE")
    caches = [pathlib.Path(override)] if override else (
        ([pathlib.Path(project) / ".surface/plugins"] if project else [])
        + [pathlib.Path(fallback)]
    )
    for plugin in discover(project):
        name = f"libsurface_plugin_{plugin}.so"
        candidates = [cache / platform / name for cache in caches]
        source = next((path for path in candidates if path.is_file()), None)
        if source is None:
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
