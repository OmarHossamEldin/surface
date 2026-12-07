#!/usr/bin/env python3
"""Verify native classes, animations and BackHandler on an Android emulator."""

import argparse
import csv
import io
from pathlib import Path
import subprocess
import time


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--serial", required=True)
    parser.add_argument("--port", type=int, default=5038)
    parser.add_argument("--apk", type=Path, required=True)
    parser.add_argument("--package", default="dev.surfacephp.nativeapi")
    parser.add_argument("--artifacts", type=Path, required=True)
    args = parser.parse_args()
    args.artifacts.mkdir(parents=True, exist_ok=True)

    def adb(*command, binary=False):
        return subprocess.check_output(
            ["adb", "-P", str(args.port), "-s", args.serial, *command],
            text=not binary,
        )

    def wait_for_text(expected, artifact, button_y=None):
        deadline = time.monotonic() + 35
        path = args.artifacts / f"{artifact}.png"
        text = ""
        while time.monotonic() < deadline:
            path.write_bytes(adb("exec-out", "screencap", "-p", binary=True))
            result = subprocess.check_output(
                ["tesseract", str(path), "stdout", "--psm", "11", "tsv"],
                text=True, stderr=subprocess.DEVNULL,
            )
            rows = list(csv.DictReader(io.StringIO(result), delimiter="\t"))
            text = " ".join(row["text"] for row in rows if row.get("text"))
            if expected.casefold() in text.casefold():
                if button_y is None:
                    return
                # Fixture has a fixed vertical layout on the private
                # emulator. OCR ignores white text on the blue buttons.
                width, height = map(int, subprocess.check_output(
                    ["identify", "-format", "%w %h", str(path)], text=True
                ).split())
                adb("shell", "input", "tap", str(width // 4), str(round(height * button_y)))
                return
            time.sleep(0.5)
        raise RuntimeError(f"{expected!r} not found: {text}")

    adb("install", "-r", str(args.apk.resolve()))
    activity = f"{args.package}/dev.surfacephp.app.SurfaceActivity"
    adb("shell", "am", "force-stop", args.package)
    adb("shell", "am", "start", "-W", "-n", activity)
    try:
        wait_for_text("Waiting", "initial", 0.413)
        wait_for_text("Native class count: 1", "class", 0.307)
        wait_for_text("Animation done", "animation", 0.36)
        wait_for_text("Motion done", "motion", 0.501)
        deadline = time.monotonic() + 15
        while time.monotonic() < deadline:
            focus = adb("shell", "dumpsys", "window")
            if not any(args.package in line for line in focus.splitlines() if "mCurrentFocus=" in line):
                print("Android native class, animation, motion and BackHandler passed")
                return
            time.sleep(0.5)
        raise RuntimeError("BackHandler.exitApp did not leave the app")
    finally:
        (args.artifacts / "logcat.txt").write_text(adb("logcat", "-d", "-t", "1000"))


if __name__ == "__main__":
    main()
