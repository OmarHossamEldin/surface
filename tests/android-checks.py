"""Surface Checks on the disposable API 35 emulator. Requires Russian Tesseract data."""
import csv
import io
import os
from pathlib import Path
import subprocess
import sys
import time
import xml.etree.ElementTree as ET
import re

if os.environ.get("SURFACE_ANDROID_EPHEMERAL") != "1":
    raise RuntimeError("Requires the disposable emulator")
out = Path(sys.argv[2]).parent / "checks-test"
out.mkdir(exist_ok=True)
app = "dev.surfacephp.checks"
component = app + "/dev.surfacephp.app.SurfaceActivity"


def adb(*args):
    return subprocess.check_output(["adb", "-P", "5038", "-s", "emulator-5560", *args])


def find(word, lang="rus", attempts=8):
    for _ in range(attempts):
        time.sleep(.5)
        path = out / f"{word}.png"
        path.write_bytes(adb("exec-out", "screencap", "-p"))
        raw = subprocess.check_output(["tesseract", path, "stdout", "-l", lang, "--psm", "11", "-c", "tessedit_create_tsv=1"],
                                      text=True, stderr=subprocess.DEVNULL)
        words = []
        for row in csv.DictReader(io.StringIO(raw), delimiter="\t"):
            if not row["text"].strip():
                continue
            words.append(row["text"])
            if row["text"].lower().strip(".,:") == word.lower():
                print(word, flush=True)
                return [str(int(row[pos]) + int(row[size]) // 2)
                        for pos, size in (("left", "width"), ("top", "height"))]
    raise AssertionError((word, words))


def click(word, lang="rus"):
    adb("shell", "input", "tap", *find(word, lang))


def action(index):
    y = int(find("Радио")[1]) + 84 + index * 106
    adb("shell", "input", "tap", "350", str(y))


def system_button(*labels):
    adb("shell", "uiautomator", "dump", "/sdcard/dialog.xml")
    root = ET.fromstring(adb("shell", "cat", "/sdcard/dialog.xml"))
    buttons = {n.get("resource-id", "").split("/")[-1]: n for n in root.iter("node") if n.get("clickable") == "true"}
    node = next((n for key, n in buttons.items() if key in labels or n.get("content-desc") in labels), None)
    if node is None:
        node = next((n for n in root.iter("node") if n.get("text") in labels), None)
    assert node is not None, [(k, n.get("content-desc")) for k, n in buttons.items()]
    x, y, right, bottom = map(int, re.findall(r"\d+", node.attrib["bounds"]))
    adb("shell", "input", "tap", str((x + right) // 2), str((y + bottom) // 2))


adb("install", "-g", sys.argv[2])
adb("shell", "am", "start", "-W", "-n", "dev.surfacephp.fixture/dev.surfacephp.plugins.nfc.Contracts")
contracts = adb("shell", "logcat", "-d", "-s", "SurfaceFixture:I", "AndroidRuntime:E")
assert b"NDEF codec passed" in contracts and b"Map intents passed" in contracts, contracts[-1800:]
print("Android NDEF codec and external map intents passed", flush=True)
adb("install", "-g", sys.argv[1])
adb("shell", "pm", "revoke", app, "android.permission.CAMERA")
adb("shell", "am", "start", "-W", "-n", component)
time.sleep(2)
action(0)
system_button("permission_deny_button")
find("Нет")
action(0)
system_button("permission_allow_foreground_only_button")
find("разрешена")
action(5)
find("350")
click("Система")
action(0)
find("Зажми")
action(3)
find("71")
adb("shell", "input", "keyevent", "HOME")
time.sleep(15)
adb("shell", "am", "start", "-W", "-n", component)
action(4)
find("выполнена")


def map_status(zoom):
    adb("shell", "uiautomator", "dump", "/sdcard/map.xml")
    nodes = ET.fromstring(adb("shell", "cat", "/sdcard/map.xml"))
    labels = [n.get("text", "") for n in nodes.iter("node")]
    assert "Tour Eiffel" in labels and any(f"OpenStreetMap contributors · z{zoom}" in s for s in labels), labels
    assert all(n.get("package") == app for n in nodes.iter("node") if n.get("text") == "Tour Eiffel")
    if os.getenv("SURFACE_TEST_LIVE_MAP") == "1":
        assert f"© OpenStreetMap contributors · z{zoom}" in labels, labels
    print("Embedded map:", next(s for s in labels if "OpenStreetMap" in s), flush=True)
    (out / f"map-{zoom}.png").write_bytes(adb("exec-out", "screencap", "-p"))


click("Отправка")
action(6)
time.sleep(4)
map_status(14)
adb("shell", "input", "swipe", "550", "950", "850", "950", "400")
system_button("+")
system_button("CENTER", "Center")
time.sleep(3)
map_status(15)
adb("shell", "input", "keyevent", "BACK")
action(4)
find("обновление")
click("Телефон")
adb("shell", "pm", "grant", "com.android.camera2", "android.permission.CAMERA")
for _ in range(2):
    action(1)
    time.sleep(3)
    system_button("Shutter")
    time.sleep(2)
    system_button("Done", "Confirm", "Review done", "done_button", "review_done", "btn_done")
    find("Снимков")
click("Отправка")
action(1)
find("Sharing", "eng")
adb("shell", "input", "swipe", "520", "1620", "520", "280", "450")
time.sleep(1)
system_button("MediaProbe")
time.sleep(2)
log = adb("shell", "logcat", "-d", "-s", "SurfaceFixture:I", "AndroidRuntime:E")
assert b"JPEGs decoded: 2" in log, log[-1200:]
