#!/usr/bin/env python3
"""Verify a packaged PHP Todo application's real Android UI and persistence."""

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
    parser.add_argument("--apk", type=Path, required=True)
    parser.add_argument("--package", default="dev.surfacephp.app")
    parser.add_argument("--artifacts", type=Path, default=ROOT / ".surface/android/todo-test")
    parser.add_argument("--reset-data", action="store_true", help="Clear this test app's data on an isolated emulator")
    args = parser.parse_args()
    args.artifacts.mkdir(parents=True, exist_ok=True)

    def adb(*command, binary=False):
        return subprocess.run(
            ["adb", "-P", str(args.port), "-s", args.serial, *command],
            capture_output=True, text=not binary, check=True,
        ).stdout

    def ocr(name):
        path = args.artifacts / f"{name}.png"
        path.write_bytes(adb("exec-out", "screencap", "-p", binary=True))
        width, height = map(int, subprocess.check_output(
            ["identify", "-format", "%w %h", str(path)], text=True
        ).split())
        crop = args.artifacts / f"{name}-ocr.png"
        top = height // 24
        subprocess.run(
            ["magick", str(path), "-crop", f"{width * 3 // 4}x{height * 2 // 5}+0+{top}",
             "+repage", "-colorspace", "gray", "-threshold", "45%", "-negate",
             "-alpha", "off", str(crop)], check=True,
        )
        result = subprocess.run(
            ["tesseract", str(crop), "stdout", "--psm", "11", "tsv"],
            capture_output=True, text=True, check=True,
        )
        rows = [row for row in csv.DictReader(io.StringIO(result.stdout), delimiter="\t")
                if row.get("text", "").strip()]
        for row in rows:
            row["top"] = str(int(row["top"]) + top)
        return rows

    def wait_for(name, pattern, timeout=25):
        deadline = time.monotonic() + timeout
        text = ""
        while time.monotonic() < deadline:
            rows = ocr(name)
            text = " ".join(row["text"] for row in rows)
            if re.search(pattern, text, re.IGNORECASE):
                return rows
            time.sleep(0.5)
        raise RuntimeError(f"{pattern!r} not visible: {text}")

    def position(rows, word):
        row = next((row for row in rows if row["text"].casefold() == word.casefold()), None)
        if not row:
            raise RuntimeError(f"Missing control {word!r}: {[row['text'] for row in rows]}")
        return (int(row["left"]) + int(row["width"]) // 2,
                int(row["top"]) + int(row["height"]) // 2)

    def tap(x, y):
        adb("shell", "input", "tap", str(x), str(y))

    pids = set()
    def launch():
        adb("shell", "am", "force-stop", args.package)
        result = adb("shell", "am", "start", "-W", "-n", f"{args.package}/dev.surfacephp.app.SurfaceActivity")
        if "Error" in result:
            raise RuntimeError(result)
        pids.update(adb("shell", "pidof", args.package).split())

    if adb("get-state").strip() != "device":
        raise RuntimeError("ADB device is not online")
    print(adb("install", "-r", str(args.apk.resolve())).strip())
    if args.reset_data:
        if not args.serial.startswith("emulator-"):
            raise RuntimeError("Data reset is only supported on a test emulator")
        print(adb("shell", "pm", "clear", args.package).strip())
    launch()
    try:
        rows = wait_for("initial", r"0\s+tasks\s+remaining")
        x, y = position(rows, "Add")
        # The fixed-width input is immediately left of the Add button.
        tap(x // 2, y)
        adb("shell", "input", "text", "surface%stest")
        rows = wait_for("typed", r"surface\s+test")
        tap(*position(rows, "Add"))
        rows = wait_for("added", r"1\s+tasks\s+remaining")
        print("ANDROID TODO: entered and added a task")
        # "Surface" can also match the heading. Use the task's unique second word.
        x, y = position(rows, "test")
        tap(max(20, x - 120), y)
        wait_for("completed", r"0\s+tasks\s+remaining")
        print("ANDROID TODO: completed the task")
        launch()
        rows = wait_for("restarted", r"0\s+tasks\s+remaining")
        if "test" not in [row["text"].casefold() for row in rows]:
            raise RuntimeError("Task was not restored after process restart")
        print("ANDROID TODO: restored completion after process restart")
        tap(*position(rows, "Delete"))
        wait_for("deleted", r"0\s+tasks\s+remaining")
        launch()
        rows = wait_for("empty", r"0\s+tasks\s+remaining")
        if "delete" in [row["text"].casefold() for row in rows]:
            raise RuntimeError("Deleted task was restored")
        print("Android Todo UI and persistence tests passed")
    finally:
        (args.artifacts / "logcat.txt").write_text("\n".join(
            adb("logcat", "-d", "--pid", pid) for pid in sorted(pids)
        ))


if __name__ == "__main__":
    main()
