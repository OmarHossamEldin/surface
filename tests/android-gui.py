#!/usr/bin/env python3
"""Install the counter APK and verify real Android touch interaction."""

import argparse
import csv
import io
from pathlib import Path
import re
import subprocess
import time


ROOT = Path(__file__).resolve().parents[1]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--serial", required=True)
    parser.add_argument("--port", type=int, default=5037)
    parser.add_argument("--apk", type=Path, default=ROOT / "dist/surface-android.apk")
    parser.add_argument("--package", default="dev.surfacephp.app")
    parser.add_argument("--artifacts", type=Path, default=ROOT / ".surface/android/gui-test")
    parser.add_argument("--lifecycle", action="store_true", help="Exercise background/resume on a test emulator")
    args = parser.parse_args()
    args.artifacts.mkdir(parents=True, exist_ok=True)

    def adb(*command, binary=False):
        result = subprocess.run(
            ["adb", "-P", str(args.port), "-s", args.serial, *command],
            capture_output=True, text=not binary,
        )
        if result.returncode:
            raise RuntimeError(f"ADB {command[0]} failed: {result.stderr or result.stdout}")
        return result.stdout

    def capture(name):
        path = args.artifacts / f"{name}.png"
        path.write_bytes(adb("exec-out", "screencap", "-p", binary=True))
        width, height = map(int, subprocess.check_output(
            ["identify", "-format", "%w %h", str(path)], text=True
        ).split())
        # The counter is in the upper-left; crop away Android's navigation
        # bars and large blank space that confuse full-screen OCR.
        top = height // 24
        cropped = args.artifacts / f"{name}-ocr.png"
        rows = []
        for filters in ([], ["-threshold", "45%", "-negate"]):
            subprocess.run(
                ["magick", str(path), "-crop", f"{width // 2}x{height // 5}+0+{top}",
                 "+repage", "-colorspace", "gray", *filters,
                 "-alpha", "off", str(cropped)], check=True,
            )
            result = subprocess.run(
                ["tesseract", str(cropped), "stdout", "--psm", "11", "tsv"],
                capture_output=True, text=True, check=True,
            )
            detected = [row for row in csv.DictReader(io.StringIO(result.stdout), delimiter="\t")
                        if row.get("text", "").strip()]
            for row in detected:
                row["top"] = str(int(row["top"]) + top)
            rows.extend(detected)
        return rows

    def wait_for_count(count, name, timeout=35):
        deadline = time.monotonic() + timeout
        last_words = []
        previous = None
        while time.monotonic() < deadline:
            rows = capture(name)
            last_words = [row["text"] for row in rows]
            center = None
            if re.search(rf"\bcount\s*:\s*{count}\b", " ".join(last_words), re.IGNORECASE):
                button = next((row for row in rows if row["text"].casefold() == "increment"), None)
                if button:
                    center = (int(button["left"]) + int(button["width"]) // 2,
                              int(button["top"]) + int(button["height"]) // 2)
                    # System bar insets can move the button after the first frame.
                    if center == previous:
                        return center
            previous = center
            time.sleep(0.5)
        raise RuntimeError(f"Count {count} not visible; last OCR: {last_words}")

    if adb("get-state").strip() != "device":
        raise RuntimeError("ADB device is not online")
    print(adb("install", "-r", str(args.apk.resolve())).strip())
    activity = f"{args.package}/dev.surfacephp.app.SurfaceActivity"
    adb("shell", "am", "force-stop", args.package)
    print(adb("shell", "am", "start", "-W", "-n", activity).strip())
    try:
        x, y = wait_for_count(0, "counter-0")
        print("ANDROID: rendered Count: 0")
        for count in (1, 2):
            adb("shell", "input", "tap", str(x), str(y))
            x, y = wait_for_count(count, f"counter-{count}")
            print(f"ANDROID: tap {count} rendered Count: {count}")
        if args.lifecycle:
            adb("shell", "input", "keyevent", "KEYCODE_HOME")
            time.sleep(1)
            adb("shell", "am", "start", "-W", "-n", activity)
            # A retained surface can be visible during the launcher transition
            # before its window is ready to receive touch input.
            deadline = time.monotonic() + 15
            while True:
                focus = adb("shell", "dumpsys", "window")
                if any(args.package in line for line in focus.splitlines() if "mCurrentFocus=" in line):
                    break
                if time.monotonic() >= deadline:
                    raise RuntimeError("Counter window did not regain focus")
                time.sleep(0.25)
            time.sleep(1)
            x, y = wait_for_count(2, "counter-resumed")
            print("ANDROID: background/resume preserved Count: 2")
            adb("shell", "input", "tap", str(x), str(y))
            wait_for_count(3, "counter-3")
            print("ANDROID: tap after resume rendered Count: 3")
        print("Android GUI interaction tests passed")
    finally:
        (args.artifacts / "logcat.txt").write_text(adb("logcat", "-d", "-t", "1000"))
        (args.artifacts / "crash.txt").write_text(adb("logcat", "-b", "crash", "-d"))
        (args.artifacts / "surface-logcat.txt").write_text(adb("logcat", "-d", "-s", "SurfacePHP", "AndroidRuntime"))


if __name__ == "__main__":
    main()
