"""Exercise the adaptive example on the private SurfacePHP Android emulator."""
import csv
import io
import re
from pathlib import Path
import subprocess
import sys
import time

port, serial, apk, example = sys.argv[1:]
directory = Path(__file__).resolve().parents[1] / f".surface/android/{example}-test"
directory.mkdir(exist_ok=True, parents=True)
package = f"dev.surfacephp.{example}"


def adb(*args):
    return subprocess.check_output(["adb", "-P", port, "-s", serial, *args])


def visible(word, name, absent=()):
    image = directory / f"{name}.png"
    deadline = time.monotonic() + 25
    while time.monotonic() < deadline:
        image.write_bytes(adb("exec-out", "screencap", "-p"))
        result = subprocess.check_output(["tesseract", image, "stdout", "--psm", "11", "tsv"],
                                         text=True, stderr=subprocess.DEVNULL)
        rows = list(csv.DictReader(io.StringIO(result), delimiter="\t"))
        if any(row["text"].lower() in absent for row in rows):
            time.sleep(0.3)
            continue
        for row in rows:
            if row["text"].lower() == word.lower():
                print(name, word)
                return (str(int(row["left"]) + int(row["width"]) // 2),
                        str(int(row["top"]) + int(row["height"]) // 2))
        time.sleep(0.4)
    raise RuntimeError(f"{word} missing: {[r['text'] for r in rows if r['text']]}")


def button(index, label):
    # Isolate each blue button before OCR: full-screen OCR skips white-on-blue text.
    image = directory / f"{label}.png"
    deadline = time.monotonic() + 12
    while time.monotonic() < deadline:
        image.write_bytes(adb("exec-out", "screencap", "-p"))
        width = int(subprocess.check_output(["identify", "-format", "%w", image]))
        pixels = subprocess.check_output(["magick", image, "-crop", f"1x+{width//2}+0",
                                          "+repage", "-depth", "8", "rgb:-"])
        blue = bytes(b > r + 100 for r, b in zip(pixels[::3], pixels[2::3]))
        bands = list(re.finditer(b"\x01{30,}", blue))
        if len(bands) > index:
            top, end = bands[index].span()
            crop = f"{width//2}x{end-top-10}+{width//18}+{top+5}"
            line = subprocess.check_output(["magick", image, "-crop", crop, "+repage",
                                            "-colorspace", "Gray", "-negate", "-depth", "8", "pgm:-"])
            text = subprocess.check_output(["tesseract", "stdin", "stdout", "--psm", "7"],
                                           input=line, stderr=subprocess.DEVNULL).decode().lower()
            if label.lower() in text:
                print("Button:", text.strip())
                return width//2, (top+end)//2
        time.sleep(0.3)
    raise RuntimeError(f"Missing button: {label}")


def tap(x, y):
    adb("shell", "input", "tap", str(x), str(y))


def verify_window():
    visible("Ready", "initial")
    tap(*button(0, "Dim"))
    button(0, "Restore")
    visible("Applied", "dimmed")
    windows = adb("shell", "dumpsys", "window", "windows")
    (directory / "dimmed.txt").write_bytes(windows)
    assert re.search(rb"(?:sbrt|screenBrightness)=0\.3", windows)
    tap(*button(0, "Restore"))
    button(0, "Dim")
    x, y = button(1, "Protect")
    tap(x, y)
    deadline = time.monotonic() + 5
    while time.monotonic() < deadline:
        windows = adb("shell", "dumpsys", "window", "windows")
        if re.search(rb"\bSECURE\b", windows):
            break
        time.sleep(0.2)
    else:
        (directory / "secure.txt").write_bytes(windows)
        raise RuntimeError("Missing FLAG_SECURE")
    tap(x, y)
    button(1, "Protect")
    adb("shell", "settings", "put", "global", "display_features", "hinge-[530,0,550,2400]-flat")
    x, _ = visible("Display", "panes")
    assert int(x) > 550, "Detail crossed hinge"
    adb("shell", "settings", "delete", "global", "display_features")
    tap(*button(2, "Mini"))
    deadline = time.monotonic() + 12
    while time.monotonic() < deadline:
        activities = adb("shell", "dumpsys", "activity", "activities").decode()
        tasks = re.split(r"\n\s*\* Task\{", activities)
        if any("mode=pinned" in task.splitlines()[0] and package in task for task in tasks if task):
            (directory / "pip.png").write_bytes(adb("exec-out", "screencap", "-p"))
            print("Android pinned the window example")
            return
        time.sleep(0.3)
    (directory / "activities.txt").write_text(activities)
    raise RuntimeError("The window example did not enter PiP")


adb("install", "-r", apk)
ime_setting = "show_ime_with_hard_keyboard"
original = adb("shell", "settings", "get", "secure", ime_setting).decode().strip()
original_features = adb("shell", "settings", "get", "global", "display_features").decode().strip()
try:
    adb("shell", "am", "start", "-W", "-n", f"{package}/dev.surfacephp.app.SurfaceActivity")
    if example == "window":
        verify_window()
        sys.exit(0)
    visible("compact", "compact")
    visible("Portrait", "portrait")
    tap(*button(2, "awake"))
    tap(*button(2, "sleep"))
    button(2, "awake")
    tap(*button(3, "immersive"))
    tap(*button(3, "restore"))
    button(3, "immersive")
    x, first = button(0, "increment")
    _, second = button(1, "keyboard")
    adb("shell", "settings", "put", "secure", ime_setting, "1")
    tap(x, (first+second)//2)
    visible("Typing", "typing")
    tap(*button(1, "keyboard"))
    button(3, "immersive")
    adb("shell", "wm", "user-rotation", "lock", "1")
    visible("Landscape", "landscape")
    x, y = button(0, "increment")
    # Beyond the untransformed right edge (1 / 1.3 of the available width).
    tap(round(x * 1.85), y)
    visible("1", "scaled-tap")
    adb("shell", "wm", "user-rotation", "lock", "0")
    visible("Portrait", "upright")
    # Feed Android's Window Extensions provider, not the app's JNI bridge.
    adb("shell", "settings", "put", "global", "display_features", "hinge-[530,0,550,2400]-flat")
    visible("hinge", "hinge")
    adb("shell", "settings", "put", "global", "display_features", "fold-[540,0,540,2400]-half-opened")
    visible("halfOpened", "fold")
    adb("shell", "settings", "delete", "global", "display_features")
    visible("compact", "unfolded", absent=("fold", "hinge", "halfopened"))
finally:
    if original_features == "null":
        adb("shell", "settings", "delete", "global", "display_features")
    else:
        adb("shell", "settings", "put", "global", "display_features", original_features)
    if original == "null":
        adb("shell", "settings", "delete", "secure", ime_setting)
    else:
        adb("shell", "settings", "put", "secure", ime_setting, original)
    adb("shell", "wm", "user-rotation", "free")
    adb("shell", "am", "force-stop", package)
    (directory / "logcat.txt").write_bytes(adb("logcat", "-d", "-s", "SurfacePHP", "AndroidRuntime"))
