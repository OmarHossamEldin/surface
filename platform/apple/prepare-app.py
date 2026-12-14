"""Stage a SurfacePHP mobile app and an Apple Info.plist (NSH backend; no bundled renderer resources)."""
import json
import os
from pathlib import Path
import plistlib
import re
import runpy
import shutil
import subprocess
import sys

root, bundle = map(Path, sys.argv[1:3])
project = Path(sys.argv[3]) if sys.argv[3] else None
platform, minimum, sdk_version = sys.argv[4:7]
identifier = os.environ.get("SURFACE_APPLE_APP_ID", "dev.surfacephp.app")
label = os.environ.get("SURFACE_APPLE_LABEL", "SurfacePHP")
if not re.fullmatch(r"[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+", identifier) or not label.strip():
    sys.exit("Invalid Apple bundle identifier or display name")

app = bundle / "surface-app"
subprocess.run([sys.executable, str(root / "scripts/stage-php-sdk.py"), str(root), str(app)], check=True)
(app / "app").mkdir()


def copy_project(source, destination):
    destination.mkdir()
    for path in source.iterdir():
        if path.name in {".git", ".env", "target"} or path.name.startswith(".env."):
            continue
        if source == project and path.name in {"dist", "build", ".surface"}:
            continue
        if path.is_symlink():
            sys.exit(f"Apple packaging does not support symlinks: {path}")
        if path.is_dir():
            copy_project(path, destination / path.name)
        elif path.is_file():
            shutil.copy2(path, destination / path.name)
        else:
            sys.exit(f"Unsupported project file: {path}")


if project:
    if not (project / "app.php").is_file():
        sys.exit("Project must contain app.php")
    copy_project(project, app / "app/project")
    entry = "project/app.php"
else:
    shutil.copy2(os.environ.get("SURFACE_APPLE_APP", root / "examples/counter.php"), app / "app/counter.php")
    entry = "counter.php"

(app / "app/main.php").write_text(f"""<?php
declare(strict_types=1);

putenv('SURFACE_AUTOLOAD='.dirname(__DIR__).'/autoload.php');
$entry = __DIR__.'/{entry}';
chdir(dirname($entry));
require $entry;
""")

info = {
    "CFBundleIdentifier": identifier,
    "CFBundleDisplayName": label,
    "CFBundleName": label,
    "CFBundleExecutable": "surface",
    "CFBundlePackageType": "APPL",
    "CFBundleInfoDictionaryVersion": "6.0",
    "CFBundleVersion": "1",
    "CFBundleShortVersionString": "1.0",
    "CFBundleSupportedPlatforms": [platform],
    "MinimumOSVersion": minimum,
    "DTPlatformVersion": sdk_version,
    "LSRequiresIPhoneOS": True,
    "UIDeviceFamily": [3] if platform.startswith("AppleTV") else [1, 2],
    "UILaunchScreen": {},
}
if platform.startswith("iPhone"):
    resolver = runpy.run_path(str(root / "scripts/native-features.py"))
    enabled = (set(resolver["FEATURES"]) if not project or os.environ.get("SURFACE_FULL_RUNTIME") == "1"
               else resolver["resolve"](project))
    if project and (project / "vendor/composer/installed.json").is_file():
        packages = json.loads((project / "vendor/composer/installed.json").read_text())["packages"]
        for item in packages:
            extra = item.get("extra", {})
            if isinstance(extra, dict):
                plugin = extra.get("surfacephp", {}).get("plugin")
                if isinstance(plugin, str):
                    enabled.add(plugin)
    if "qr_scanner" in enabled:
        info["NSCameraUsageDescription"] = os.environ.get(
            "SURFACE_APPLE_NSCameraUsageDescription", f"{label} uses the camera to scan codes"
            + (" and take photos." if "camera" in enabled else ".")
        )
    if "force_update" in enabled and os.environ.get("SURFACE_APP_STORE_ID"):
        info["SurfaceAppStoreID"] = os.environ["SURFACE_APP_STORE_ID"]
    if "permissions" in enabled:
        for key in ("NSCameraUsageDescription", "NSMicrophoneUsageDescription", "NSContactsUsageDescription"):
            if os.environ.get("SURFACE_APPLE_" + key):
                info[key] = os.environ["SURFACE_APPLE_" + key]
    if os.environ.get("SURFACE_APPLE_GO") == "1":
        info["NSLocalNetworkUsageDescription"] = "Connect to your SurfacePHP development server over the local network."
        info["NSAppTransportSecurity"] = {"NSAllowsLocalNetworking": True}
        info["CFBundleShortVersionString"] = os.environ["SURFACE_GO_VERSION"]
        info["CFBundleVersion"] = os.environ["SURFACE_GO_BUILD"]
    for capability, key, default in (
        ("camera", "NSCameraUsageDescription", f"{label} takes photos you choose to capture."),
        ("ble", "NSBluetoothAlwaysUsageDescription", f"{label} connects to nearby Bluetooth devices you select."),
        ("nfc", "NFCReaderUsageDescription", f"{label} reads and writes tags when you start a scan."),
        ("contacts", "NSContactsUsageDescription", f"{label} lets you select or add a contact."),
        ("photos", "NSPhotoLibraryUsageDescription", f"{label} lets you select photos from your library."),
        ("location", "NSLocationWhenInUseUsageDescription", f"{label} uses your location while you use the app."),
        ("speech", "NSMicrophoneUsageDescription", f"{label} listens when you start speech recognition."),
        ("speech", "NSSpeechRecognitionUsageDescription", f"{label} turns your speech into text."),
    ):
        if capability in enabled and key not in info:
            info[key] = os.environ.get("SURFACE_APPLE_" + key, default)
    if "push" in enabled:
        info["UIBackgroundModes"] = ["remote-notification"]
    if "background_tasks" in enabled:
        info.setdefault("UIBackgroundModes", []).append("fetch")
        info["BGTaskSchedulerPermittedIdentifiers"] = [identifier + ".refresh"]
    info["UIApplicationSupportsMultipleScenes"] = False
    info["UIApplicationSceneManifest"] = {
        "UIApplicationSupportsMultipleScenes": False,
        "UISceneConfigurations": {},
    }
    info["CADisableMinimumFrameDurationOnPhone"] = True
    info["UISupportedInterfaceOrientations"] = [
        "UIInterfaceOrientationPortrait", "UIInterfaceOrientationLandscapeLeft",
        "UIInterfaceOrientationLandscapeRight",
    ]
    info["UISupportedInterfaceOrientations~ipad"] = [
        *info["UISupportedInterfaceOrientations"], "UIInterfaceOrientationPortraitUpsideDown",
    ]
    if "biometrics" in enabled:
        info["NSFaceIDUsageDescription"] = os.environ.get(
            "SURFACE_APPLE_FACE_ID_REASON", f"{label} uses Face ID to authenticate you."
        )
with (bundle / "Info.plist").open("wb") as output:
    plistlib.dump(info, output)
