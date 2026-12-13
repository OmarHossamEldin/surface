"""Exercise Android BLE against a virtual peripheral with a name only in GAP."""
import asyncio
import csv
import io
from pathlib import Path
import subprocess
import sys
import time

from bumble import hci
from bumble.device import Device
from bumble.gatt import Characteristic, Service
from bumble.transport import open_transport


serial, port, apk = sys.argv[1:]
package = "dev.surfacephp.pluginsprobe"
screen = Path(__file__).resolve().parents[1] / ".surface/android/ble.png"


def adb(*args):
    return subprocess.check_output(["adb", "-P", port, "-s", serial, *args])


def tap_button(index):
    # Locate the wide blue controls by their left edge. OCR misses white-on-blue labels.
    width = int(subprocess.check_output(["identify", "-format", "%w", str(screen)]))
    x = width // 13
    pixels = subprocess.check_output(["magick", str(screen), "-crop", f"1x+{x}+0", "+repage",
                                      "-depth", "8", "rgb:-"])
    runs = []
    for y, (red, green, blue) in enumerate(zip(*[iter(pixels)] * 3)):
        if blue > 200 and red < 90 and green < 160:
            if not runs or runs[-1][1] != y - 1:
                runs.append([y, y])
            runs[-1][1] = y
    buttons = [(a + b) // 2 for a, b in runs if b - a > 20]
    if len(buttons) <= index:
        raise RuntimeError(f"Missing button {index}: {buttons}")
    adb("shell", "input", "tap", str(width // 2), str(buttons[index]))


def wait_text(expected, button=None):
    deadline = time.monotonic() + 25
    while time.monotonic() < deadline:
        screen.write_bytes(adb("exec-out", "screencap", "-p"))
        raw = subprocess.check_output(["tesseract", str(screen), "stdout", "--psm", "11", "tsv"],
                                      text=True, stderr=subprocess.DEVNULL)
        rows = [r for r in csv.DictReader(io.StringIO(raw), delimiter="\t") if r["text"]]
        text = " ".join(row["text"] for row in rows)
        if expected.casefold() in text.casefold():
            if button is not None:
                tap_button(button)
            return
        time.sleep(0.4)
    raise RuntimeError(f"Missing {expected!r}: {text}")


async def main():
    adb("install", "-r", str(Path(apk).resolve()))
    for permission in ("BLUETOOTH_SCAN", "BLUETOOTH_CONNECT"):
        adb("shell", "pm", "grant", package, "android.permission." + permission)
    adb("shell", "cmd", "bluetooth_manager", "enable")
    adb("shell", "am", "start", "-W", "-n", package + "/dev.surfacephp.app.SurfaceActivity")
    async with await open_transport("tcp-client:127.0.0.1:17307") as transport:
        device = Device.with_hci("SurfaceProbe", hci.Address("F0:12:34:56:78:90"),
                                 transport.source, transport.sink)
        field = Characteristic("2c65e2f1-4a0f-4f87-93c5-7c4178812b1a",
                               Characteristic.Properties.READ | Characteristic.Properties.WRITE,
                               Characteristic.Permissions.READABLE | Characteristic.Permissions.WRITEABLE,
                               b"initial")
        device.add_service(Service("2c65e2f0-4a0f-4f87-93c5-7c4178812b1a", [field]))
        await device.power_on()
        # Flags and a test company ID, deliberately no local name in either packet.
        await device.start_advertising(advertising_data=bytes.fromhex("02010604ffffff01"),
                                       scan_response_data=b"")
        await asyncio.to_thread(wait_text, "BLE: Ready", 2)
        await asyncio.to_thread(wait_text, "BLE: Found 1", 5)
        await asyncio.to_thread(wait_text, "Connected: SurfaceProbe", 6)
        await asyncio.to_thread(wait_text, "BLE: Verified")
        assert field.value == bytes([0, 127, 128, 255])
        await asyncio.to_thread(tap_button, 4)
        await asyncio.to_thread(wait_text, "BLE: disconnected")
        print("Android BLE: discovery, GATT connection, GAP name, binary write/read and disconnect passed")


asyncio.run(asyncio.wait_for(main(), timeout=100))
