"""List static plugin sources declared by the application's installed packages."""
import json
import re
import sys
from pathlib import Path

project = Path(sys.argv[1])
metadata = project / "vendor/composer/installed.json"
if not metadata.is_file():
    sys.exit(0)

vendor = metadata.parent.parent.resolve()
seen = set()
for package in json.loads(metadata.read_text())["packages"]:
    surface = package.get("extra", {}).get("surfacephp", {})
    plugin = surface.get("plugin")
    if plugin is None:
        continue
    if not isinstance(plugin, str) or not re.fullmatch(r"[a-z][a-z0-9_]{0,63}", plugin) or plugin in seen:
        sys.exit(f"Invalid or duplicate plugin ID: {plugin}")
    seen.add(plugin)
    name = package["name"]
    install = package.get("install-path", f"../{name}")
    package_dir = (metadata.parent / install).resolve()
    if not package_dir.is_relative_to(vendor):
        sys.exit(f"Plugin package is outside vendor: {plugin}")
    source = (package_dir / "native/apple-mobile/Plugin.m").resolve()
    if not source.is_relative_to(package_dir):
        sys.exit(f"Apple mobile backend is outside vendor: {plugin}")
    if not source.is_file():
        if sys.argv[2:] == ["--available-only"]:
            print(f"Surface Go: no Apple mobile backend for {plugin}", file=sys.stderr)
            continue
        sys.exit(f"No Apple mobile backend installed for plugin '{plugin}'")
    if "\n" in str(source):
        sys.exit("Plugin paths must not contain newlines")
    print(f"{plugin}={source}")
