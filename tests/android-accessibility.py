"""Read native control semantics via Android's accessibility service, without OCR."""
import re
import subprocess
import sys
import time
from xml.etree import ElementTree

serial, port, apk = sys.argv[1:]
package = "dev.surfacephp.window"


def adb(*args):
    return subprocess.check_output(["adb", "-P", port, "-s", serial, *args], timeout=60)


def control(label, activate=False):
    deadline = time.monotonic() + 20
    entries = []
    while time.monotonic() < deadline:
        data = adb("exec-out", "uiautomator", "dump", "/dev/tty")
        if b"</hierarchy>" not in data:
            continue
        tree = ElementTree.fromstring(data[:data.index(b"</hierarchy>") + len(b"</hierarchy>")])
        entries = [node.attrib for node in tree.iter("node") if node.get("package") == package]
        for attrs in entries:
            if label not in (attrs["text"], attrs["content-desc"]):
                continue
            if activate:
                if attrs["class"] != "android.widget.Button":
                    continue
                assert attrs["enabled"] == attrs["clickable"] == "true", attrs
                x, y, right, bottom = map(int, re.findall(r"\d+", attrs["bounds"]))
                assert right > x and bottom > y
                adb("shell", "input", "tap", str((x + right) // 2), str((y + bottom) // 2))
            print(label, attrs["class"], attrs["bounds"], flush=True)
            return
    raise RuntimeError((label, [(a["class"], a["text"], a["content-desc"]) for a in entries]))


adb("install", "-r", apk)
adb("shell", "am", "start", "-W", "-n", package + "/dev.surfacephp.app.SurfaceActivity")
try:
    control("Ready")
    control("Details", activate=True)
    control("Back", activate=True)
    control("Ready")
finally:
    adb("shell", "am", "force-stop", package)
