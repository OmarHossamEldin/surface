"""Exercise packaged PHP framework fixtures in Android's system WebView."""
from pathlib import Path
import csv
import io
import re
import subprocess
import sys
import time
from xml.etree import ElementTree

serial, port, apk, work, framework = sys.argv[1:]
assert framework in ("symfony", "laravel") and serial == "emulator-5560" and port == "5038"
package = "dev.surfacephp." + framework


def adb(*args):
    return subprocess.check_output(["adb", "-P", port, "-s", serial, *args], timeout=60)


def find(label, tap=False, picker=False):
    deadline = time.monotonic() + 40
    texts = []
    while time.monotonic() < deadline:
        data = adb("exec-out", "uiautomator", "dump", "/dev/tty")
        if b"</hierarchy>" not in data:
            continue
        tree = ElementTree.fromstring(data[:data.index(b"</hierarchy>") + len(b"</hierarchy>")])
        texts = []
        for node in tree.iter("node"):
            if picker and not node.get("package", "").endswith(".documentsui"):
                continue
            if not picker and node.get("package") != package:
                continue
            text = node.get("text") or node.get("content-desc") or ""
            texts.append(text)
            if label.casefold() not in text.casefold() or (label == "Save" and text.casefold() != "save"):
                continue
            if tap:
                x, y, right, bottom = map(int, re.findall(r"\d+", node.get("bounds")))
                adb("shell", "input", "tap", str((right + x) // 2), str((bottom + y) // 2))
            print(label, flush=True)
            return
        if "Fatal error" in " ".join(texts):
            break
        if picker:
            continue
        # Chromium sometimes omits the live form subtree from UIAutomator.
        image = adb("exec-out", "screencap", "-p")
        tsv = subprocess.check_output(["tesseract", "stdin", "stdout", "--psm", "11", "tsv"],
                                      input=image, stderr=subprocess.DEVNULL).decode()
        rows = list(csv.DictReader(io.StringIO(tsv), delimiter="\t"))
        if not tap and label.replace(" ", "") in "".join(row["text"] for row in rows):
            print(label, flush=True)
            return
        for row in rows:
            if tap and row["text"] == label:
                x = int(row["left"]) + int(row["width"]) // 2
                y = int(row["top"]) + int(row["height"]) // 2
                adb("shell", "input", "tap", str(x), str(y))
                return
    Path(work, "web-failure.png").write_bytes(adb("exec-out", "screencap", "-p"))
    raise AssertionError((label, " ".join(texts)[:900]))


def start():
    adb("shell", "am", "start", "-W", "-n", package + "/dev.surfacephp.web.WebActivity")


adb("install", "-r", apk)
adb("shell", "pm", "clear", package)
try:
    start()
    find("Count: 0")
    find("Increment", True)
    find("Count: 1")
    find("Passcode", True)
    adb("shell", "input", "text", "1234")
    adb("shell", "input", "keyevent", "KEYCODE_ENTER")
    find("Alice")
    adb("shell", "am", "start", "-W", "-a", "android.intent.action.MAIN", "-c", "android.intent.category.HOME")
    adb("shell", "am", "force-stop", package)
    start()
    find("Alice")
    find("Restored profile")
    find("Increment", True)
    find("Count: 2")
    if framework == "laravel":
        find("Advance", True)
        find("Livewire: 1")
    find("Draft", True)
    for part, expected in (("sur", "sur"), ("face", "surface"), ("php", "surfacephp")):
        adb("shell", "input", "text", part)
        find("Preview: " + expected)
    find("Save", True)
    find("Saved: surfacephp")
    find("Verify", True)
    find("Uploads passed")
    for link, suffix in (("Export", "csv"), ("Report", "pdf")):
        find(link, True)
        find("Save", True, picker=True)
        path = f"/sdcard/Download/{framework}.{suffix}"
        deadline = time.monotonic() + 15
        while time.monotonic() < deadline:
            payload = adb("exec-out", "cat", path)
            if suffix == "csv" and payload == b"user,count\nAlice,2\n":
                break
            if suffix == "pdf" and payload.endswith(b"%%EOF\n"):
                assert b"Count: 2" in subprocess.check_output(["pdftotext", "-", "-"], input=payload)
                break
            time.sleep(0.3)
        else:
            raise AssertionError((path, adb("shell", "ls", "/sdcard/Download"), payload[:80]))
        print(f"{framework}: verified {suffix} download", flush=True)
finally:
    adb("shell", "am", "force-stop", package)
