"""Build a disposable WKWebView simulator host for the shared router test."""
import json
import os
from pathlib import Path
import platform
import plistlib
import subprocess
import sys
import tempfile
import time


def sim(*args, **kwargs):
    return subprocess.check_output(["xcrun", "simctl", *args], text=True, **kwargs).strip()


app = "dev.surfacephp.webprobe"
if len(sys.argv) == 2:
    device = sys.argv[1]
    sim("launch", device, app, env={**os.environ, **{
        "SIMCTL_CHILD_" + key: os.environ[key] for key in ("SURFACE_TEST_URL", "SURFACE_TEST_SCRIPT")
    }})
    result = Path(sim("get_app_container", device, app, "data")) / "Documents/result"
    for _ in range(240):
        if result.exists():
            assert result.read_text() == "passed", result.read_text()
            print("iOS WKWebView: two authenticated submissions passed")
            sys.exit(0)
        time.sleep(0.25)
    raise RuntimeError("No WKWebView result")

devices = json.loads(sim("list", "devices", "available", "-j"))["devices"]
device = next(d["udid"] for runtime in reversed(list(devices)) if "iOS" in runtime
              for d in devices[runtime] if d["name"].startswith("iPhone") and d["isAvailable"])
with tempfile.TemporaryDirectory() as tmp:
    bundle = Path(tmp) / "WebProbe.app"
    bundle.mkdir()
    (bundle / "Info.plist").write_bytes(plistlib.dumps({
        "CFBundleIdentifier": app, "CFBundleExecutable": "WebProbe", "CFBundleName": "WebProbe",
        "CFBundlePackageType": "APPL", "CFBundleVersion": "1", "CFBundleShortVersionString": "1.0",
        "MinimumOSVersion": "17.0", "UILaunchScreen": {}, "UIDeviceFamily": [1, 2],
        "NSAppTransportSecurity": {"NSAllowsLocalNetworking": True},
    }))
    subprocess.run(["xcrun", "--sdk", "iphonesimulator", "swiftc", "-target",
                    f"{platform.machine()}-apple-ios17.0-simulator", Path(__file__).with_name("WebProbe.swift"),
                    "-o", bundle / "WebProbe"], check=True)
    subprocess.run(["codesign", "--force", "--sign", "-", bundle], check=True)
    try:
        sim("bootstatus", device, "-b")
        sim("install", device, bundle)
        subprocess.run([sys.executable, Path(__file__).with_name("desktop.py"), sys.executable,
                        __file__, device], check=True)
    finally:
        sim("shutdown", device)
