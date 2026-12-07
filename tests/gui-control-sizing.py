#!/usr/bin/env python3
"""Test native resize grips, content-sized fields and unstyled controls."""
import os
from pathlib import Path
import secrets
import subprocess
import sys
import tempfile
import time

from Xlib import X, XK, Xatom, display
from Xlib.ext import xinput, xtest

from gui import ROOT, SDK, click, screenshot, terminate, wait_until, words


def rgb(path):
    width, height = map(int, subprocess.check_output(
        ["magick", str(path), "-format", "%w %h", "info:"], text=True
    ).split())
    pixels = subprocess.check_output(["magick", str(path), "-depth", "8", "rgb:-"])
    return width, height, pixels


def bounds(image, color):
    width, height, pixels = image
    indexes = [i // 3 for i in range(0, len(pixels), 3) if pixels[i:i+3] == color]
    assert indexes, color
    xs = [i % width for i in indexes]
    ys = [i // width for i in indexes]
    return min(xs), min(ys), max(xs) + 1, max(ys) + 1


def pixel(image, x, y):
    width, _, pixels = image
    offset = (y * width + x) * 3
    return pixels[offset:offset+3]


def marker(path, text):
    return next((int(r["left"]), int(r["top"]), int(r["width"]), int(r["height"]))
                for r in words(path) if r["text"] == text)


def main():
    artifacts = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else ROOT / ".surface/gui-control-sizing"
    artifacts.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(prefix="surface-control-sizing-") as tmp:
        authority = Path(tmp) / "authority"
        authority.touch(mode=0o600)
        number = next(n for n in range(110, 140)
                      if not Path(f"/tmp/.X{n}-lock").exists()
                      and not Path(f"/tmp/.X11-unix/X{n}").exists())
        name = f":{number}"
        subprocess.run(["xauth", "-f", str(authority), "add", name, ".", secrets.token_hex(16)], check=True)
        environment = {**os.environ, "DISPLAY": name, "XAUTHORITY": str(authority),
                       "GDK_BACKEND": "x11"}
        os.environ["XAUTHORITY"] = str(authority)
        app = server = connection = None
        project = ROOT / "tests/runtime/control-sizing"
        with (artifacts / "app.log").open("w") as log:
            try:
                server = subprocess.Popen(
                    ["Xwayland", name, "-auth", str(authority), "-nolisten", "tcp",
                     "-noreset", "-geometry", "1024x768"], stderr=log)
                wait_until(lambda: Path(f"/tmp/.X11-unix/X{number}").exists())
                connection = display.Display(name)
                # Prevent physical pointer movement on the host Wayland seat
                # from interfering with synthetic input on this private server.
                for device in connection.xinput_query_device(xinput.AllDevices).devices:
                    if device.name.startswith("xwayland-"):
                        connection.xinput_change_device_property(
                            device.deviceid, connection.intern_atom("Device Enabled"),
                            Xatom.INTEGER, X.PropModeReplace, (8, [0]))
                connection.sync()
                binary = os.environ.get("SURFACE_TEST_BINARY")
                command = [binary, str(project / "app.php")] if binary else [str(SDK), "run", str(project)]
                app = subprocess.Popen(command, env=environment, stdout=log, stderr=subprocess.STDOUT)
                window = wait_until(lambda: next((w for w in connection.screen().root.query_tree().children
                                                   if w.get_wm_name() == "Control sizing"), None))
                window.configure(x=0, y=0)
                window.set_input_focus(X.RevertToParent, X.CurrentTime)
                connection.sync()
                time.sleep(0.5)

                def capture(label):
                    path = artifacts / f"{label}.png"
                    screenshot(window, path)
                    return path

                appearance = capture("appearance")
                image = rgb(appearance)
                x, y, width, _ = marker(appearance, "NormalButton")
                assert pixel(image, x+width//2, y-5) != b"\xff\xff\xff"
                x, y, width, height = marker(appearance, "BareButton")
                assert pixel(image, x+width//2, y-5) == b"\xff\xff\xff"
                fixed_x, fixed_y, _, _ = marker(appearance, "FixedMarker")
                assert pixel(image, fixed_x-40, fixed_y+4) != b"\xff\xff\xff"
                check_x, check_y, _, _ = marker(appearance, "BareCheck")
                assert pixel(image, check_x-13, check_y+5) == b"\xff\xff\xff"
                click(connection, window, x+width//2, y+height//2)
                time.sleep(0.3)
                clicked = capture("bare-button-clicked")
                marker(clicked, "Clicked")
                x, y, width, height = marker(clicked, "BareCheck")
                click(connection, window, x+width//2, y+height//2)
                time.sleep(0.3)
                marker(capture("bare-checkbox-checked"), "Checked")

                colors = [bytes.fromhex(c) for c in ("fb2c36", "00c950", "2b7fff", "efb100")]
                for index, delta in enumerate(((45, 30), (40, 0), (0, 35), (0, 0))):
                    initial = bounds(rgb(capture(f"resize-{index}-before")), colors[index])
                    x, y = initial[2] - 5, initial[3] - 5
                    origin = connection.screen().root.translate_coords(window, 0, 0)
                    xtest.fake_input(connection, X.MotionNotify, x=origin.x+x, y=origin.y+y)
                    xtest.fake_input(connection, X.ButtonPress, 1)
                    connection.sync()
                    time.sleep(0.02)
                    xtest.fake_input(connection, X.MotionNotify, x=origin.x+x+45 if index == 0 else origin.x+x+40,
                                     y=origin.y+y+30 if index == 0 else origin.y+y+35)
                    xtest.fake_input(connection, X.ButtonRelease, 1)
                    connection.sync()
                    time.sleep(0.3)
                    final = bounds(rgb(capture(f"resize-{index}-after")), colors[index])
                    assert (final[2]-final[0]-initial[2]+initial[0],
                            final[3]-final[1]-initial[3]+initial[1]) == delta, (initial, final, delta)

                before = capture("fields-before")
                content = marker(before, "ContentMarker")
                fixed = marker(before, "FixedMarker")
                assert fixed[0] - content[0] > 150
                click(connection, window, content[0]-30, content[1]+5)
                for letter in "abcdefghijklmno":
                    key = connection.keysym_to_keycode(XK.string_to_keysym(letter))
                    xtest.fake_input(connection, X.KeyPress, key)
                    xtest.fake_input(connection, X.KeyRelease, key)
                connection.sync()
                time.sleep(0.5)
                after = capture("fields-after")
                assert marker(after, "ContentMarker")[0] > content[0] + 60
                assert marker(after, "FixedMarker")[0] == fixed[0]
                # The private Xwayland window may lose host compositor focus
                # while screenshots run, so explicitly focus its text field.
                window.set_input_focus(X.RevertToParent, X.CurrentTime)
                click(connection, window, 40, content[1]+5)
                control = connection.keysym_to_keycode(XK.string_to_keysym("Control_L"))
                select_all = connection.keysym_to_keycode(XK.string_to_keysym("a"))
                xtest.fake_input(connection, X.KeyPress, control)
                xtest.fake_input(connection, X.KeyPress, select_all)
                xtest.fake_input(connection, X.KeyRelease, select_all)
                xtest.fake_input(connection, X.KeyRelease, control)
                key = connection.keysym_to_keycode(XK.string_to_keysym("BackSpace"))
                assert key != 0
                xtest.fake_input(connection, X.KeyPress, key)
                xtest.fake_input(connection, X.KeyRelease, key)
                xtest.fake_input(connection, X.KeyPress, select_all)
                xtest.fake_input(connection, X.KeyRelease, select_all)
                connection.sync()
                time.sleep(0.5)
                shrunk = capture("fields-shrunk")
                assert abs(marker(shrunk, "ContentMarker")[0] - content[0]) < 3
                assert marker(shrunk, "FixedMarker")[0] == fixed[0]

                print("Native resize axes, field sizing and bare control interaction passed.")
            finally:
                if connection:
                    connection.close()
                terminate(app)
                terminate(server)


if __name__ == "__main__":
    main()
