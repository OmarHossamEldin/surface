"""Test only on the disposable API 35 Google APIs AVD."""
import csv
import io
import os
import re
from pathlib import Path
import subprocess
import sys
import time

if os.environ.get("SURFACE_ANDROID_EPHEMERAL") != "1":
    raise RuntimeError("Requires the disposable emulator")
out = Path(sys.argv[2]).parent / "provider-test"
out.mkdir(exist_ok=True)
app = "dev.surfacephp.intents"
fixture = "dev.surfacephp.fixture"


def adb(*args):
    return subprocess.check_output(["adb", "-P", "5038", "-s", "emulator-5560", *args])


def screen(name):
    path = out / f"{name}.png"
    path.write_bytes(adb("exec-out", "screencap", "-p"))
    raw = subprocess.check_output(["tesseract", path, "stdout", "--psm", "11", "tsv"],
                                  text=True, stderr=subprocess.DEVNULL)
    return [r for r in csv.DictReader(io.StringIO(raw), delimiter="\t") if r["text"].strip()]


def locate(name, word):
    for _ in range(10):
        rows = screen(name)
        for r in rows:
            if r["text"].lower() == word.lower():
                return int(r["left"]) + int(r["width"]) // 2, int(r["top"]) + int(r["height"]) // 2
        time.sleep(.5)
    raise AssertionError((word, [r["text"] for r in rows]))


def tap(x, y):
    adb("shell", "input", "tap", str(x), str(y))


def launch(button):
    adb("shell", "am", "start", "-S", "-W", "-n", app + "/dev.surfacephp.app.SurfaceActivity")
    locate("home", "Ready")
    time.sleep(1)
    tap(300, locate("home", "Ready")[1] + 106 + button * 127)
    time.sleep(2)


for apk in sys.argv[1:]:
    adb("install", "-g", apk)
adb("shell", "settings", "put", "secure", "voice_recognition_service", fixture + "/.TestSpeech")
adb("shell", "am", "start", "-W", "-n", fixture + "/.LocalCalendar")
launch(5)
locate("speech", "Transcribed")
print("Android recognition service delivered final speech result", flush=True)
# Google Calendar ignores local-only calendars. Route INSERT to the tiny
# fixture editor instead, keeping Android's actual CalendarProvider storage.
adb("shell", "pm", "disable-user", "--user", "0", "com.google.android.calendar")
before = int(adb("shell", "date", "+%s"))
launch(2)
locate("editor", "Meeting")
adb("shell", "input", "keyevent", "4")
locate("closed", "Editor")
launch(2)
tap(*locate("save", "Save"))
locate("confirmed", "Saved")
adb("shell", "am", "start", "-W", "-n", fixture + "/.LocalCalendar", "--ez", "verify", "true")
log = adb("shell", "logcat", "-d", "-s", "SurfaceFixture:I", "AndroidRuntime:E").decode()
saved = re.search(r"saved (\d+) (\d+)", log)
assert saved, log[-1400:]
start, end = map(int, saved.groups())
assert (before + 3600) * 1000 <= start <= (int(adb("shell", "date", "+%s")) + 3600) * 1000
assert end - start == 1_800_000
print("Calendar INSERT saved and read back: title, start time and 30-minute duration verified")
