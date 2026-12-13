"""Standalone packages must not pull their NSH counterparts into Core."""
import json
from pathlib import Path
import runpy
import subprocess
import sys
import tempfile


root = Path(__file__).resolve().parents[1]
resolve = runpy.run_path(str(root / "scripts/native-features.py"))["resolve"]
with tempfile.TemporaryDirectory() as work:
    project = Path(work)
    packages = []
    for name in ("biometrics", "camera", "clipboard", "device", "files", "haptics",
                 "location", "network", "notifications", "permissions", "qr-scanner",
                 "secure-storage", "share"):
        packages.append({"name": "surfacephp/" + name,
                         "extra": {"surfacephp": {"plugin": name.replace("-", "_")}}})
    installed = project / "vendor/composer/installed.json"
    installed.parent.mkdir(parents=True)
    installed.write_text(json.dumps({"packages": packages}))
    assert resolve(project) == set()
    packages.append({"name": "surfacephp/charts"})
    installed.write_text(json.dumps({"packages": packages}))
    (project / "composer.json").write_text(json.dumps({
        "extra": {"surfacephp": {"features": ["files", "share"]}}
    }))
    assert resolve(project) == {"charts", "share", "files"}

if len(sys.argv) > 1:
    catalog = json.loads(subprocess.check_output([sys.argv[1], "--nsh-api"]))
    modules = {m["name"] for m in catalog["modules"]}
    services = {s.split(".")[0] for s in catalog["services"]}
    optional = {"Camera", "Location", "Photos", "Push", "Share", "Speech",
                "Clipboard", "Picker", "FileDialog", "Haptics", "Notifications"}
    assert not optional & (modules | services), optional & (modules | services)
    assert {"Accessibility", "Keyboard", "Image"} <= modules
    assert {"Platform", "Dimensions", "Element"} <= services
    assert not any(c["name"] in {"PhotosPicker", "Plot", "Editor", "Terminal"}
                   for c in catalog["components"])
    print(f"Core: {len(modules)} modules, {len(catalog['services'])} services")
