"""Stage a SurfacePHP mobile app and an Apple Info.plist (NSH backend; no bundled renderer resources)."""
import json
import os
from pathlib import Path
import plistlib
import re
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
    for key, default in {
        "NSCameraUsageDescription": f"{label} takes photos you choose to capture.",
        "NSPhotoLibraryUsageDescription": f"{label} lets you select photos from your library.",
        "NSLocationWhenInUseUsageDescription": f"{label} uses your location while you use the app.",
        "NSMicrophoneUsageDescription": f"{label} listens when you start speech recognition.",
        "NSSpeechRecognitionUsageDescription": f"{label} turns your speech into text.",
    }.items():
        info[key] = os.environ.get("SURFACE_APPLE_" + key, default)
    info["UIBackgroundModes"] = ["remote-notification"]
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
    if project and (project / "vendor/composer/installed.json").is_file():
        packages = json.loads((project / "vendor/composer/installed.json").read_text())["packages"]
        if any(item.get("extra", {}).get("surfacephp", {}).get("plugin") == "biometrics" for item in packages):
            info["NSFaceIDUsageDescription"] = os.environ.get(
                "SURFACE_APPLE_FACE_ID_REASON", f"{label} uses Face ID to authenticate you."
            )
with (bundle / "Info.plist").open("wb") as output:
    plistlib.dump(info, output)
