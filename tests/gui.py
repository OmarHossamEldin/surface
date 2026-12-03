#!/usr/bin/env python3
"""Exercise the actual Makepad GUI in a private rootful Xwayland server."""

import csv
import io
import json
import os
from pathlib import Path
import secrets
import subprocess
import sys
import tempfile
import time

from Xlib import X, XK, display
from Xlib.ext import xtest


ROOT = Path(__file__).resolve().parents[1]
SDK = ROOT / "dist/surface-sdk-release/surface"


def wait_until(predicate, timeout=8):
    deadline = time.monotonic() + timeout
    while time.monotonic() < deadline:
        result = predicate()
        if result:
            return result
        time.sleep(0.1)
    raise RuntimeError("Timed out waiting for GUI state")


def terminate(process):
    if process and process.poll() is None:
        process.terminate()
        try:
            process.wait(timeout=5)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()


def screenshot(window, path):
    geometry = window.get_geometry()
    root = window.query_tree().root
    origin = root.translate_coords(window, 0, 0)
    screen = root.get_geometry()
    width = min(geometry.width, screen.width - origin.x)
    height = min(geometry.height, screen.height - origin.y)
    if origin.x < 0 or origin.y < 0 or width <= 0 or height <= 0:
        raise RuntimeError(f"Window is outside the private display: {origin.x}, {origin.y}")
    image = root.get_image(origin.x, origin.y, width, height, X.ZPixmap, 0xFFFFFFFF)
    subprocess.run(
        ["magick", "-size", f"{width}x{height}", "-depth", "8",
         "BGRA:-", "-alpha", "off", str(path)],
        input=image.data, check=True,
    )


def words(path):
    result = subprocess.run(
        ["tesseract", str(path), "stdout", "--psm", "11", "tsv"],
        capture_output=True, text=True, check=True,
    )
    return [row for row in csv.DictReader(io.StringIO(result.stdout), delimiter="\t")
            if row.get("text", "").strip()]


def position(window, artifact, text):
    screenshot(window, artifact)
    rows = words(artifact)
    for row in rows:
        if row["text"].casefold() == text.casefold():
            return (int(row["left"]) + int(row["width"]) // 2,
                    int(row["top"]) + int(row["height"]) // 2)
    raise RuntimeError(f"Cannot locate {text!r}; OCR: {[row['text'] for row in rows]}")


def click(connection, window, x, y):
    # XTest delivers real pointer events on this private display only.
    origin = connection.screen().root.translate_coords(window, 0, 0)
    xtest.fake_input(connection, X.MotionNotify, x=origin.x + x, y=origin.y + y)
    xtest.fake_input(connection, X.ButtonPress, 1)
    xtest.fake_input(connection, X.ButtonRelease, 1)
    connection.sync()


def drag(connection, window, x, y, end_x):
    origin = connection.screen().root.translate_coords(window, 0, 0)
    xtest.fake_input(connection, X.MotionNotify, x=origin.x + x, y=origin.y + y)
    xtest.fake_input(connection, X.ButtonPress, 1)
    connection.sync()
    for offset in range(1, 11):
        xtest.fake_input(connection, X.MotionNotify,
                         x=origin.x + x + (end_x - x) * offset // 10, y=origin.y + y)
        connection.sync()
        time.sleep(0.03)
    xtest.fake_input(connection, X.ButtonRelease, 1)
    connection.sync()


def type_text(connection, text):
    for character in text:
        symbol = XK.string_to_keysym("space" if character == " " else character)
        keycode = connection.keysym_to_keycode(symbol)
        if not keycode:
            raise RuntimeError(f"No keycode for {character!r}")
        xtest.fake_input(connection, X.KeyPress, keycode)
        xtest.fake_input(connection, X.KeyRelease, keycode)
    connection.sync()


def main():
    artifacts = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else ROOT / ".surface/gui-test"
    artifacts.mkdir(parents=True, exist_ok=True)
    server = app = connection = None
    with tempfile.TemporaryDirectory(prefix="surface-gui-") as temporary:
        private = Path(temporary)
        number = next(n for n in range(90, 110)
                      if not Path(f"/tmp/.X11-unix/X{n}").exists()
                      and not Path(f"/tmp/.X{n}-lock").exists())
        name = f":{number}"
        authority = private / "Xauthority"
        authority.touch(mode=0o600)
        subprocess.run(["xauth", "-f", str(authority), "add", name, ".", secrets.token_hex(16)],
                       check=True)
        environment = {**os.environ, "DISPLAY": name, "XAUTHORITY": str(authority),
                       "XDG_DATA_HOME": str(private / "data")}
        log = (artifacts / "xwayland.log").open("w")
        app_log = (artifacts / "app.log").open("w")
        try:
            server = subprocess.Popen(
                ["Xwayland", name, "-auth", str(authority), "-nolisten", "tcp",
                 "-noreset", "-geometry", "1024x768"],
                stdout=log, stderr=subprocess.STDOUT,
            )
            os.environ["XAUTHORITY"] = str(authority)
            wait_until(lambda: Path(f"/tmp/.X11-unix/X{number}").exists())
            connection = display.Display(name)
            app = subprocess.Popen([str(SDK), "run", str(ROOT / "examples/todo")],
                                   env=environment, stdout=app_log, stderr=subprocess.STDOUT)

            def find_window(title):
                for window in connection.screen().root.query_tree().children:
                    if window.get_wm_name() == title:
                        if window.get_attributes().map_state == X.IsViewable:
                            return window
                return None

            window = wait_until(lambda: find_window("Surface Todo"))
            window.configure(x=0, y=0)
            window.set_input_focus(X.RevertToParent, X.CurrentTime)
            connection.sync()
            time.sleep(1)
            screenshot(window, artifacts / "initial.png")
            print("Initial OCR:", [row["text"] for row in words(artifacts / "initial.png")])
            # Locate the input placeholder and button in actual rendered pixels.
            add_x, add_y = position(window, artifacts / "initial.png", "Add")
            click(connection, window, add_x - 100, add_y)
            type_text(connection, "surface test")
            time.sleep(0.3)
            click(connection, window, *position(window, artifacts / "typed.png", "Add"))
            storage = private / "data/surface-todo/tasks.json"
            data = wait_until(lambda: json.loads(storage.read_text()) if storage.exists() else None)
            key = next(iter(data))
            assert data[key] == {"title": "surface test", "done": False}, data
            time.sleep(0.3)
            screenshot(window, artifacts / "added.png")
            print("ADD: actual keyboard + click persisted task:", data[key])
            task_x, task_y = position(window, artifacts / "added.png", "test")
            click(connection, window, max(30, task_x - 70), task_y)
            wait_until(lambda: json.loads(storage.read_text())[key]["done"] is True)
            time.sleep(0.3)
            screenshot(window, artifacts / "completed.png")
            print("CHECKBOX: clicked task, persisted done=true")
            click(connection, window, *position(window, artifacts / "completed.png", "Delete"))
            wait_until(lambda: json.loads(storage.read_text()) == [])
            time.sleep(0.3)
            screenshot(window, artifacts / "deleted.png")
            print("DELETE: clicked button, persisted empty task list")
            terminate(app)
            app = subprocess.Popen([str(SDK), "run", str(ROOT / "examples/controls")],
                                   env=environment, stdout=app_log, stderr=subprocess.STDOUT)
            window = wait_until(lambda: find_window("SurfacePHP"))
            window.configure(x=0, y=0)
            window.set_input_focus(X.RevertToParent, X.CurrentTime)
            connection.sync()
            time.sleep(0.5)
            click(connection, window, *position(window, artifacts / "controls-home.png", "settings"))
            time.sleep(0.5)
            screenshot(window, artifacts / "controls-settings.png")
            settings_words = [row["text"] for row in words(artifacts / "controls-settings.png")]
            assert "Settings" in settings_words and "35%" in settings_words, settings_words
            print("NAVIGATION: opened Settings with volume=35%")
            volume_x, volume_y = position(window, artifacts / "controls-settings.png", "35%")
            drag(connection, window, volume_x + 12, volume_y + 60, volume_x + 118)
            time.sleep(0.5)
            screenshot(window, artifacts / "controls-slider.png")
            slider_words = [row["text"] for row in words(artifacts / "controls-slider.png")]
            percentages = [int(word.rstrip("%")) for word in slider_words
                           if word.endswith("%") and word.rstrip("%").isdigit()]
            assert percentages and percentages[0] > 65, slider_words
            print(f"SLIDER: actual drag rendered volume={percentages[0]}%")
            click(connection, window, *position(window, artifacts / "controls-slider.png", "Back"))
            time.sleep(0.3)
            screenshot(window, artifacts / "controls-back.png")
            back_words = [row["text"] for row in words(artifacts / "controls-back.png")]
            assert "Controls" in back_words and "Open" in back_words, back_words
            print("NAVIGATION: returned to home")
            print("GUI interaction tests passed")
        finally:
            if connection:
                connection.close()
            terminate(app)
            terminate(server)
            log.close()
            app_log.close()


if __name__ == "__main__":
    main()
