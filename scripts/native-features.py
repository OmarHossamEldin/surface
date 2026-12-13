"""Resolve the native runtime features of a Composer application."""
import json
from pathlib import Path
import sys


FEATURES = frozenset({
    "clipboard", "files", "haptics", "notifications", "network",
    "camera", "location", "photos", "push", "share", "speech", "editor",
    "rich-editor", "charts", "terminal", "highlight", "math", "emoji-picker",
})


def resolve(project):
    selected = set()
    manifest = project / "composer.json"
    installed = project / "vendor/composer/installed.json"
    packages = []
    if manifest.is_file():
        root = json.loads(manifest.read_text())
        if not isinstance(root, dict):
            raise ValueError(f"Expected Composer object: {manifest}")
        packages.append(root)
        required = root.get("require", {})
        if not isinstance(required, dict):
            raise ValueError(f"Invalid Composer requirements: {manifest}")
        if not installed.exists() and any(
            name.startswith("surfacephp/") and name != "surfacephp/surface"
            for name in required
        ):
            raise ValueError("Missing installed packages; run composer install")
    if installed.exists():
        metadata = json.loads(installed.read_text())
        if not isinstance(metadata, dict) or not isinstance(metadata.get("packages"), list):
            raise ValueError(f"Expected Composer 2 installed.json: {installed}")
        packages.extend(metadata["packages"])
    for package in packages:
        if not isinstance(package, dict):
            raise ValueError("Invalid Composer package")
        name = package.get("name", "")
        extra = package.get("extra", {})
        surface = extra.get("surfacephp", {}) if isinstance(extra, dict) else {}
        if not isinstance(surface, dict):
            raise ValueError(f"Invalid SurfacePHP metadata for {name}")
        # Standalone plugins bundle their own implementation. A matching
        # package name must not silently link a second NSH implementation.
        if "plugin" not in surface and isinstance(name, str) and name.startswith("surfacephp/"):
            feature = name.removeprefix("surfacephp/")
            if feature in FEATURES:
                selected.add(feature)
        requested = surface.get("features", [])
        if not isinstance(requested, list) or any(
            not isinstance(item, str) or item not in FEATURES for item in requested
        ):
            raise ValueError(f"Invalid native features for {name}: {requested!r}")
        selected.update(requested)
    return selected


if __name__ == "__main__":
    try:
        print(",".join(sorted(resolve(Path(sys.argv[1])))))
    except (OSError, ValueError, TypeError) as error:
        sys.exit(f"surface: {error}")
