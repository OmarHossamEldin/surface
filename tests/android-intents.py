"""Exercise photo, speech, contact and calendar flows on a disposable Android emulator."""
import csv
import io
from pathlib import Path
import subprocess
import sys
import time

serial, port, apk = sys.argv[1:]
assert serial == "emulator-5560" and port == "5038"
artifacts = Path(__file__).resolve().parents[1] / ".surface/android/intents-test"
artifacts.mkdir(parents=True, exist_ok=True)
package = "dev.surfacephp.intents"


def adb(*args):
    return subprocess.check_output(["adb", "-P", port, "-s", serial, *args])


def screen(name):
    path = artifacts / f"{name}.png"
    path.write_bytes(adb("exec-out", "screencap", "-p"))
    raw = subprocess.check_output(["tesseract", path, "stdout", "--psm", "11", "tsv"],
                                  text=True, stderr=subprocess.DEVNULL)
    return [r for r in csv.DictReader(io.StringIO(raw), delimiter="\t") if r["text"].strip()]


def wait(word):
    for _ in range(12):
        rows = screen(word)
        for r in rows:
            if r["text"].lower() == word.lower():
                return int(r["top"]) + int(r["height"]) // 2
        time.sleep(.4)
    raise AssertionError((word, [r["text"] for r in rows]))


adb("install", "-r", apk)
adb("shell", "pm", "grant", package, "android.permission.POST_NOTIFICATIONS")
sample = artifacts / "sample.png"
subprocess.run(["magick", "-size", "256x128", "xc:#00cc88", sample], check=True)
adb("push", str(sample), "/sdcard/DCIM/sample.png")
for attempt in range(10):
    adb("shell", "am", "broadcast", "-a", "android.intent.action.MEDIA_SCANNER_SCAN_FILE",
        "-d", "file:///sdcard/DCIM/sample.png")
    time.sleep(1)
    if b"sample.png" in adb("shell", "content", "query", "--uri",
                            "content://media/external/images/media", "--projection", "_display_name"):
        break
else:
    raise AssertionError("MediaStore did not index the fixture")
adb("shell", "am", "start", "-S", "-W", "-n", package + "/dev.surfacephp.app.SurfaceActivity")
wait("Ready")
time.sleep(1)
origin = wait("Ready") + 106
adb("shell", "input", "tap", "300", str(origin + 5 * 127))
time.sleep(2)
print("Speech:", " ".join(r["text"] for r in screen("microphone")), flush=True)
adb("shell", "input", "keyevent", "4")
time.sleep(1)
wait("not-allowed")
adb("shell", "input", "tap", "300", str(origin + 4 * 127))
time.sleep(3)
print("Photos:", " ".join(r["text"] for r in screen("chooser")), flush=True)
adb("shell", "input", "keyevent", "4")
wait("Cancelled")
image = artifacts / "selection.png"
for attempt in range(4):
    adb("shell", "input", "tap", "300", str(origin + 4 * 127))
    time.sleep(3)
    image.write_bytes(adb("exec-out", "screencap", "-p"))
    pixels = subprocess.check_output(["magick", image, "-depth", "8", "rgb:-"])
    points = [i // 3 for i in range(0, len(pixels), 3)
              if pixels[i] < 20 and 185 < pixels[i+1] < 220 and 115 < pixels[i+2] < 155]
    if len(points) > 1000:
        break
    adb("shell", "input", "keyevent", "4")
    time.sleep(1)
else:
    raise AssertionError("Sample image not shown")
point = points[len(points)//2]
adb("shell", "input", "tap", str(point % 1080), str(point // 1080))
wait("Verified")
assert "64x32" in " ".join(r["text"] for r in screen("dimensions"))
print("Image cancellation, selection, scaling and decoded length verified", flush=True)
for index, label in ((0, "Picker"), (1, "Contact"), (3, "Setup"), (3, "Agenda"), (2, "Event")):
    adb("shell", "am", "start", "-S", "-W", "-n", package + "/dev.surfacephp.app.SurfaceActivity")
    wait("Ready")
    # Wait for Android to apply the status bar inset before tapping.
    time.sleep(1)
    y = wait("Ready")
    if index == 0:
        services = " ".join(r["text"] for r in screen("services"))
        print("Capabilities:", services, flush=True)
        assert "Push" in services and "Speech" in services, services
    adb("shell", "input", "tap", "300", str(y + 106 + index * 127))
    for _ in range(16):
        time.sleep(.5)
        focus = next((line for line in adb("shell", "dumpsys", "window").decode().splitlines()
                      if "mCurrentFocus=" in line), "")
        if "Window{" in focus and package not in focus and "permissioncontroller" not in focus:
            break
    time.sleep(1)
    text = " ".join(r["text"] for r in screen(label + "-result"))
    print(label, focus, text, flush=True)
    if package in focus:
        raise AssertionError(f"{label} did not open a handler: {text}")
    if label == "Event" and "com.google.android.gms.auth.uiflows.addaccount." in focus:
        print("Google Calendar requires account setup; persistence is tested in providers mode")
        adb("shell", "input", "keyevent", "4")
        continue
    assert ("contacts" if label in ("Picker", "Contact") else "calendar") in focus.lower() or (
        label == "Picker" and "Choose a contact" in text), focus
    if label == "Picker":
        adb("shell", "input", "keyevent", "4")
        wait("Cancelled")
        print("Contact picker cancellation returned null")
    elif label == "Contact":
        assert "Surface" in text and "Probe" in text and "5550100" in text.replace("-", "")
        if "ContactsEditorlite" in focus:
            adb("shell", "input", "tap", "975", "1236")
            wait("Saved")
            adb("shell", "am", "start", "-S", "-W", "-n", package + "/dev.surfacephp.app.SurfaceActivity")
            wait("Ready")
            time.sleep(1)
            adb("shell", "input", "tap", "300", str(wait("Ready") + 106))
            time.sleep(2)
            adb("shell", "input", "tap", "350", str(wait("Probe")))
            time.sleep(1)
            selected = " ".join(r["text"] for r in screen("selected"))
            print("Selected:", selected, flush=True)
            assert "Surface Probe" in selected and "5550100" in selected.replace("-", "")
    elif label == "Setup" and "WhatsNewFullScreen" in focus:
        adb("shell", "input", "tap", "1005", "2250")
        wait("Schedule")
        for _ in range(3):
            adb("shell", "input", "tap", "540", "2175")
            time.sleep(2)
            if "Schedule View" not in " ".join(r["text"] for r in screen("intro")):
                break
    elif label == "Agenda":
        assert "Jun" in text and "2030" in text, text
    elif label == "Event":
        assert "Surface Meeting" in text or "No calendars" in text, text
