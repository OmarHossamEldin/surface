"""Stage an Android application and its SDK without requiring Composer."""
import os
import hashlib
import tempfile
import importlib.util
import json
import pathlib
import re
import runpy
import shutil
import sys
import subprocess
import xml.etree.ElementTree as ET

root, stage = map(pathlib.Path, sys.argv[1:3])
project = pathlib.Path(sys.argv[3]) if sys.argv[3] else None
app = stage / "assets/surface-app"
app_id = os.environ.get("SURFACE_ANDROID_APP_ID", "dev.surfacephp.app")
label = os.environ.get("SURFACE_ANDROID_LABEL", "SurfacePHP")
if not re.fullmatch(r"[a-zA-Z][a-zA-Z0-9_]*(?:\.[a-zA-Z][a-zA-Z0-9_]*)+", app_id):
    sys.exit(f"Invalid Android application ID: {app_id}")
if not label.strip():
    sys.exit("Android application label must not be empty")

android = "http://schemas.android.com/apk/res/android"
ET.register_namespace("android", android)
manifest_path = pathlib.Path(sys.argv[4]) if len(sys.argv) > 4 else root / "platform/android/AndroidManifest.xml"
manifest = ET.parse(manifest_path)
manifest.getroot().set("package", app_id)
if "SURFACE_ANDROID_VERSION_NAME" in os.environ:
    manifest.getroot().set(f"{{{android}}}versionName", os.environ["SURFACE_ANDROID_VERSION_NAME"])
if "SURFACE_ANDROID_VERSION_CODE" in os.environ:
    code = int(os.environ["SURFACE_ANDROID_VERSION_CODE"])
    if not 1 <= code <= 2100000000:
        sys.exit("Invalid Android version code")
    manifest.getroot().set(f"{{{android}}}versionCode", str(code))
manifest.find("application").set(f"{{{android}}}label", label)
for provider in manifest.findall("application/provider"):
    if provider.get(f"{{{android}}}name") == "com.longbridge.nsh.FilesProvider":
        provider.set(f"{{{android}}}authorities", app_id + ".files")

plugin_script = pathlib.Path(__file__).with_name("stage-plugins.py") if len(sys.argv) > 4 else root / "scripts/stage-plugins.py"
spec = importlib.util.spec_from_file_location("stage_plugins", plugin_script)
plugin_module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(plugin_module)
try:
    plugins = {plugin: metadata for plugin, metadata in plugin_module.discover(project).items()
               if metadata is not None}
except (ValueError, OSError, TypeError, AttributeError) as error:
    sys.exit(f"surface: {error}")
registry = {}
permissions = set()
features = {}
resolver = runpy.run_path(str(plugin_script.with_name("native-features.py")))
runtime = (resolver["FEATURES"] if os.environ.get("SURFACE_FULL_RUNTIME") == "1"
           else resolver["resolve"](project) if project else set())
runtime_file = stage / "assets/surface-runtime-features"
if runtime_file.is_file():
    compiled = runtime_file.read_text().strip()
    missing = runtime.difference(compiled.split(","))
    if compiled != "full" and missing:
        sys.exit("Android template lacks native features: " + ", ".join(sorted(missing))
                 + ". Rebuild with SURFACE_ANDROID_FORCE_SOURCE=1.")
if "network" in runtime:
    permissions.add("android.permission.ACCESS_NETWORK_STATE")
if runtime.intersection({"notifications", "push"}):
    permissions.add("android.permission.POST_NOTIFICATIONS")
if "speech" in runtime:
    permissions.add("android.permission.RECORD_AUDIO")
if "background_tasks" in plugins:
    ET.SubElement(manifest.find("application"), "service", {
        f"{{{android}}}name": "dev.surfacephp.plugins.background_tasks.DeferredJob",
        f"{{{android}}}permission": "android.permission.BIND_JOB_SERVICE",
        f"{{{android}}}exported": "true",
    })
for capability, action in (("text_to_speech", "android.intent.action.TTS_SERVICE"),
                           ("camera", "android.media.action.IMAGE_CAPTURE"),
                           ("speech", "android.speech.RecognitionService")):
    if capability in runtime or capability in plugins:
        intent = ET.SubElement(manifest.find("queries"), "intent")
        ET.SubElement(intent, "action", {f"{{{android}}}name": action})
for plugin, metadata in plugins.items():
    cls = metadata["class"]
    if cls in registry.values():
        sys.exit(f"Duplicate Android plugin class: {cls}")
    registry[plugin] = cls
    permissions.update(metadata["permissions"])
    for name, required in metadata["features"].items():
        features[name] = features.get(name, False) or required
    for source in metadata["files"]:
        target = stage / "plugin-java" / plugin / source.relative_to(metadata["sources"])
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(source, target)

# Only SDK-pinned artifacts may be added to the Java classpath by plugins.
if any("zxing-core" in metadata["libraries"] for metadata in plugins.values()):
    cache = pathlib.Path(os.environ.get("XDG_CACHE_HOME") or pathlib.Path.home() / ".cache") / "surfacephp/android"
    cache.mkdir(parents=True, exist_ok=True)
    jar = cache / "zxing-core-3.5.3.jar"
    digest = "8d8064c1636fdaef7189dd9055c7d59950a8940a12f2293956446ec3c109fd82"
    if not jar.is_file():
        with tempfile.TemporaryDirectory(dir=cache) as temp:
            download = pathlib.Path(temp) / jar.name
            artifact = "com/google/zxing/core/3.5.3/core-3.5.3.jar"
            for host in ("repo.maven.apache.org", "maven-central.storage-download.googleapis.com"):
                result = subprocess.run(["curl", "-fsSL", "--retry", "2", "--max-time", "45",
                                         "-o", str(download), f"https://{host}/maven2/{artifact}"])
                if result.returncode == 0:
                    break
            else:
                sys.exit("ZXing Core download failed on Maven Central and its Google mirror")
            if hashlib.sha256(download.read_bytes()).hexdigest() != digest:
                sys.exit("ZXing Core download failed SHA-256 verification")
            download.replace(jar)
    data = jar.read_bytes()
    if hashlib.sha256(data).hexdigest() != digest:
        sys.exit(f"Invalid ZXing Core cache; remove {jar} and rebuild")
    (stage / "plugin-jars").mkdir()
    (stage / "plugin-jars" / jar.name).write_bytes(data)

existing_permissions = {
    item.get(f"{{{android}}}name") for item in manifest.getroot().findall("uses-permission")
}
for permission in sorted(permissions - existing_permissions):
    entry = ET.SubElement(manifest.getroot(), "uses-permission", {f"{{{android}}}name": permission})
    if permission == "android.permission.BLUETOOTH_SCAN" and "ble" in plugins:
        entry.set(f"{{{android}}}usesPermissionFlags", "neverForLocation")
for name, required in sorted(features.items()):
    ET.SubElement(manifest.getroot(), "uses-feature", {
        f"{{{android}}}name": name, f"{{{android}}}required": str(required).lower()
    })
stage.joinpath("assets", "surface-plugins.json").write_text(json.dumps(registry, sort_keys=True) + "\n")
manifest.write(stage / "AndroidManifest.xml", encoding="utf-8", xml_declaration=True)

sdk_script = pathlib.Path(__file__).with_name("stage-php-sdk.py") if len(sys.argv) > 4 else root / "scripts/stage-php-sdk.py"
subprocess.run([sys.executable, str(sdk_script), str(root), str(app),
                *(["--prebuilt"] if len(sys.argv) > 4 else [])], check=True)
if project:
    def copy_project(source, destination):
        destination.mkdir()
        for path in source.iterdir():
            if path.name in {".git", ".env"} or path.name.startswith(".env."):
                continue
            # Local Composer path mirrors can contain nested Rust build outputs.
            if path.name == "target":
                continue
            if path.parent == project and path.name in {"dist", "build", ".surface"}:
                continue
            if path.is_symlink():
                sys.exit(f"Android packaging does not support symlinks: {path}")
            if path.is_dir():
                copy_project(path, destination / path.name)
            elif path.is_file():
                shutil.copy2(path, destination / path.name)
            else:
                sys.exit(f"Unsupported project file: {path}")

    copy_project(project, app / "app/project")
    entry = "project/app.php"
else:
    shutil.copy2(os.environ.get("SURFACE_ANDROID_APP", root / "examples/counter.php"), app / "app/counter.php")
    entry = "counter.php"

(app / "app/main.php").write_text(f"""<?php
declare(strict_types=1);

putenv('SURFACE_AUTOLOAD='.dirname(__DIR__).'/autoload.php');
$entry = __DIR__.'/{entry}';
chdir(dirname($entry));
require $entry;
""")
