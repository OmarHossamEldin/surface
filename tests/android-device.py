#!/usr/bin/env python3
"""Verify that the optional native Device plugin executes inside Android."""

import argparse
from pathlib import Path
import re
import subprocess
import time

ROOT = Path(__file__).resolve().parents[1]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--serial", required=True)
    parser.add_argument("--port", type=int, default=5037)
    parser.add_argument("--apk", type=Path, required=True)
    parser.add_argument("--package", default="dev.surfacephp.device")
    args = parser.parse_args()
    artifacts = ROOT / ".surface/android/plugin-test"
    artifacts.mkdir(parents=True, exist_ok=True)

    def adb(*command, binary=False):
        return subprocess.run(
            ["adb", "-P", str(args.port), "-s", args.serial, *command],
            capture_output=True, text=not binary, check=True,
        ).stdout

    print(adb("install", "-r", str(args.apk.resolve())).strip())
    adb("shell", "am", "force-stop", args.package)
    print(adb("shell", "am", "start", "-W", "-n",
              f"{args.package}/dev.surfacephp.app.SurfaceActivity").strip())
    deadline = time.monotonic() + 30
    text = ""
    try:
        while time.monotonic() < deadline:
            path = artifacts / "device.png"
            path.write_bytes(adb("exec-out", "screencap", "-p", binary=True))
            width, height = map(int, subprocess.check_output(
                ["identify", "-format", "%w %h", str(path)], text=True
            ).split())
            crop = artifacts / "device-ocr.png"
            subprocess.run(
                ["magick", str(path), "-crop", f"{width * 2 // 3}x{height // 4}+0+{height // 24}",
                 "+repage", "-colorspace", "gray", "-threshold", "45%", "-negate",
                 "-alpha", "off", str(crop)], check=True,
            )
            result = subprocess.run(["tesseract", str(crop), "stdout", "--psm", "6"],
                                    capture_output=True, text=True, check=True)
            text = result.stdout
            if re.search(r"platform\s*:\s*android", text, re.IGNORECASE) and re.search(
                    r"architecture\s*:\s*x86[_\s-]*64", text, re.IGNORECASE):
                print(text.strip())
                print("Android native Device plugin test passed")
                return
            time.sleep(0.5)
        raise RuntimeError(f"Native plugin output not visible: {text!r}")
    finally:
        pid = adb("shell", "pidof", args.package).strip()
        if pid:
            (artifacts / "logcat.txt").write_text(adb("logcat", "-d", f"--pid={pid.split()[0]}"))


if __name__ == "__main__":
    main()
