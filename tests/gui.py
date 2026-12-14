#!/usr/bin/env python3
"""Exercise the actual NSH GUI in a private rootful Xwayland server."""

import csv
import io
import json
import os
from pathlib import Path
import secrets
import re
import subprocess
import sys
import tempfile
import time

from Xlib import X, XK, display
from Xlib.ext import xtest


ROOT = Path(__file__).resolve().parents[1]
SDK = Path(os.environ.get("SURFACE_SDK", ROOT / "dist/surface-sdk-release/surface")).resolve()


def verify_runtime(binary):
    catalog = json.loads(subprocess.check_output([binary, "--nsh-api"], timeout=15))
    names = {component["name"] for component in catalog["components"]}
    if not {"NavStack", "NavPage", "Dialog", "List"} <= names:
        raise RuntimeError(f"Expected an NSH 0.9 runtime: {binary}")
    print(f"NSH runtime: {binary} ({len(names)} components)")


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
    # NSH uses small native fonts and dark surfaces. Isolate the bright
    # lettering from colored control backgrounds before OCR.
    image = subprocess.check_output([
        "magick", str(path), "-colorspace", "gray", "-threshold", "65%",
        "-negate", "-resize", "200%", "png:-",
    ])
    result = subprocess.run(
        ["tesseract", "stdin", "stdout", "--psm", "11", "tsv"],
        input=image, capture_output=True, check=True,
    )
    rows = [row for row in csv.DictReader(io.StringIO(result.stdout.decode()), delimiter="\t")
            if row.get("text", "").strip()]
    for row in rows:
        for key in ("left", "top", "width", "height"):
            row[key] = str(int(row[key]) // 2)
    return rows


def words_after_screenshot(window, artifact):
    screenshot(window, artifact)
    return words(artifact)


def position(window, artifact, text):
    screenshot(window, artifact)
    rows = words(artifact)
    for row in rows:
        if row["text"].casefold() == text.casefold():
            return (int(row["left"]) + int(row["width"]) // 2,
                    int(row["top"]) + int(row["height"]) // 2)
    raise RuntimeError(f"Cannot locate {text!r}; OCR: {[row['text'] for row in rows]}")


def sizing_probe(connection, window, artifacts):
    def measure(label):
        path = artifacts / f"sizing-{label}.png"
        screenshot(window, path)
        pixels = subprocess.check_output(["magick", str(path), "-depth", "8", "rgb:-"])
        width = window.get_geometry().width
        boxes = []
        for color in ("fb2c36", "2b7fff", "00c950"):
            rgb = bytes.fromhex(color)
            points = [i // 3 for i in range(0, len(pixels), 3) if pixels[i:i+3] == rgb]
            if not points:
                return None
            xs = [p % width for p in points]
            boxes.append((min(xs), min(points) // width, max(xs) - min(xs) + 1,
                          (max(points) - min(points)) // width + 1))
        return boxes

    button, field, fill = wait_until(lambda: measure("before"))
    assert button[2:] == (96, 48) and field[2:] == (160, 48), (button, field)
    click(connection, window, button[0] + 48, button[1] + 24)
    time.sleep(0.4)
    wider, moved, smaller = measure("after")
    assert wider[2:] == (192, 48), wider
    assert moved == (field[0] + 96, *field[1:]), moved
    assert smaller == (fill[0] + 96, fill[1], fill[2] - 96, fill[3]), smaller
    click(connection, window, moved[0] + 30, moved[1] + 24)
    type_text(connection, "surface")
    wait_until(lambda: any(row["text"].lower() == "surface" and int(row["top"]) > moved[1] + 48
                           for row in words_after_screenshot(window, artifacts / "sizing-input.png")))
    assert measure("typed") == [wider, moved, smaller]
    print("NSH button resize, fixed input, flex layout and keyboard interaction passed")


def gpu_probe(connection, window, artifacts):
    def colors(artifact):
        path = artifacts / artifact
        screenshot(window, path)
        values = []
        for y in (56, 132, 208):
            result = subprocess.check_output(
                ["magick", str(path), "-crop", f"1x1+100+{y}", "+repage",
                 "-format", "%[fx:r] %[fx:g] %[fx:b]", "info:"], text=True,
            )
            values.append(tuple(float(value) for value in result.split()))
        return values

    def matches(artifact, expected):
        actual = colors(artifact)
        return all(abs(component - target) < 0.12
                   for color, reference in zip(actual, expected)
                   for component, target in zip(color, reference))

    window.configure(x=0, y=0)
    window.set_input_focus(X.RevertToParent, X.CurrentTime)
    connection.sync()
    red, green, blue, purple = (1, 0, 0), (0, 1, 0), (0, 0, 1), (1, 0, 1)
    wait_until(lambda: matches("gpu-initial.png", [red, red, blue]), timeout=30)
    click(connection, window, *position(window, artifacts / "gpu-before-change.png", "Change"))
    wait_until(lambda: matches("gpu-props.png", [green, red, blue]), timeout=15)
    wait_until(lambda: "drawn 1" in " ".join(row["text"] for row in
        words_after_screenshot(window, artifacts / "gpu-event.png")), timeout=15)
    click(connection, window, *position(window, artifacts / "gpu-before-animation.png", "Animate"))
    wait_until(lambda: matches("gpu-animated.png", [green, green, purple]), timeout=15)
    print("GPU: actual rendered pixels, JSON props, native events, animated GPU props and shader uniforms")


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


def plugin_probe(connection, window, artifacts, report):
    def results():
        if not report.exists():
            return {}
        lines = report.read_text().splitlines(keepends=True)
        return {name: (value, error) for name, value, error in
                (json.loads(line) for line in lines if line.endswith("\n"))}

    wait_until(lambda: len(results()) >= 11)
    path = artifacts / "plugins.png"

    def rendered():
        screenshot(window, path)
        pixels = subprocess.check_output(["magick", str(path), "-depth", "8", "rgb:-"])
        width = window.get_geometry().width

        def region(x, y, w, h):
            return b"".join(pixels[3*(row*width+x):3*(row*width+x+w)] for row in range(y, y+h))

        # Check the three bar heights and the curved line separately.
        blue = bytes.fromhex("2b7fff")
        bars = [region(x, 324, 1, 128).count(blue) for x in (76, 204, 332)]
        line = region(12, 458, 384, 132)
        formula = region(570, 12, 70, 44)
        syntax = region(425, 116, 180, 34)
        return (bars == [32, 128, 64] and max(line[2::3]) > 180
                and max(formula) > 200 and max(syntax[2::3]) > 180
                and any(g > r + 30 for r, g in zip(syntax[::3], syntax[1::3])))

    wait_until(rendered)
    click(connection, window, 420, 231)
    wait_until(lambda: "emoji" in results())
    data = results()
    for name, (_, error) in data.items():
        if name in ("recent", "register"):
            assert error, (name, data)
        else:
            assert error is None, (name, data)
    assert data["editor"][0] == "Changed"
    assert data["rich"][0]["content"][0]["content"][0]["text"] == "Inserted"
    assert data["terminal"][0].rstrip() == "Written"
    assert data["emoji"][0]["emoji"] == "😀"
    assert data["thread"][0] == dict(banner=True, list=False, sound=True, badge=False)
    assert data["push"][0] is False and data["speech"][0] is False
    assert data["photos"][0] == "unavailable" and data["picker"][0] is False
    assert data["recognize"][0] == {"type": "end", "error": "unavailable"}
    print("Seven UI packages, push preferences and Linux unavailable paths passed")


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
                       "GDK_BACKEND": "x11", "XDG_DATA_HOME": str(private / "data")}
        runtime = os.environ.get("SURFACE_RUNTIME")
        verify_runtime(SDK if os.environ.get("SURFACE_RELOAD_ONLY") == "1" else runtime or SDK)

        def launch(entry):
            command = [runtime, str(entry)] if runtime else [str(SDK), "run", str(entry.parent)]
            return subprocess.Popen(command, env=environment, stdout=app_log,
                                    stderr=subprocess.STDOUT)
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
            def find_window(title):
                for window in connection.screen().root.query_tree().children:
                    if window.get_wm_name() == title:
                        if window.get_attributes().map_state == X.IsViewable:
                            return window
                return None

            if os.environ.get("SURFACE_CONTRACTS_ONLY") == "1":
                catalog = private / "catalog.json"
                catalog.write_bytes(subprocess.check_output([runtime or SDK, "--nsh-api"]))
                environment.update(SURFACE_DATA_DIR=str(artifacts), SURFACE_CATALOG=str(catalog))
                report = artifacts / "contracts.jsonl"
                report.unlink(missing_ok=True)
                app = launch(ROOT / "tests/runtime/native-contract/app.php")
                def finished():
                    if app.poll() is not None:
                        raise RuntimeError(f"Native probe exited: {app.returncode}")
                    return report.exists() and '["complete",true,null]' in report.read_text()
                wait_until(finished, timeout=40)
                results = [json.loads(line) for line in report.read_text().splitlines()][:-1]
                failures = [row for row in results if not row[1]]
                assert not failures, failures
                print(f"{len(results)} native calls passed ({len(set(row[0] for row in results))} distinct checks)")
                return
            if os.environ.get("SURFACE_PLUGINS_ONLY") == "1":
                environment["SURFACE_DATA_DIR"] = str(artifacts)
                report = artifacts / "results.jsonl"
                report.unlink(missing_ok=True)
                app = launch(ROOT / "tests/runtime/plugin-ui/app.php")
                window = wait_until(lambda: find_window("Plugin probe"))
                window.configure(x=0, y=0)
                window.set_input_focus(X.RevertToParent, X.CurrentTime)
                connection.sync()
                plugin_probe(connection, window, artifacts, report)
                return
            if os.environ.get("SURFACE_SIZING_ONLY") == "1":
                app = launch(ROOT / "tests/runtime/control-sizing/app.php")
                window = wait_until(lambda: find_window("Control sizing"))
                window.configure(x=0, y=0)
                window.set_input_focus(X.RevertToParent, X.CurrentTime)
                connection.sync()
                sizing_probe(connection, window, artifacts)
                return
            if os.environ.get("SURFACE_GPU_ONLY") == "1":
                app = launch(ROOT / "tests/runtime/gpu/app.php")
                window = wait_until(lambda: find_window("Surface GPU Probe"), timeout=30)
                gpu_probe(connection, window, artifacts)
                return
            if os.environ.get("SURFACE_RELOAD_ONLY") == "1":
                project = private / "reload"
                project.mkdir()
                entry = project / "app.php"
                source = """<?php
require getenv('SURFACE_AUTOLOAD');
$count = new Surface\\Signal(0);
Surface\\App::run(fn () => new Surface\\Column('root', [
    new Surface\\Text('hello', 'Reload one'),
    new Surface\\Text('count', 'Count: '.$count->get()),
    new Surface\\Button('increment', 'Increment', fn () => $count->value++),
], padding: 24), 'Surface Reload', 480, 320);
"""
                entry.write_text(source)
                app = subprocess.Popen([str(SDK), "run", str(project)], env=environment,
                                       stdout=app_log, stderr=subprocess.STDOUT)
                def contains(text, artifact):
                    window = find_window("Surface Reload")
                    return window is not None and text in " ".join(row["text"] for row in
                        words_after_screenshot(window, artifacts / artifact))
                wait_until(lambda: contains("Reload one", "reload-one.png"), timeout=20)
                window = find_window("Surface Reload")
                click(connection, window, *position(window, artifacts / "reload-increment.png", "Increment"))
                wait_until(lambda: contains("Count: 1", "reload-count.png"))
                entry.write_text(source.replace("Reload one", "Reload two").replace(
                    "$count = new", "\n// An edit above the declaration\n$count = new"))
                wait_until(lambda: contains("Reload two", "reload-two.png")
                           and contains("Count: 1", "reload-restored.png"), timeout=20)
                print("Default CLI live reload: changed PHP source rendered with preserved Signal state")
                return
            if os.environ.get("SURFACE_FINANCE_ONLY") == "1":
                app = launch(ROOT / "examples/finance/app.php")
                window = wait_until(lambda: find_window("Ledger / SurfacePHP"))
                window.configure(x=0, y=0)
                window.set_input_focus(X.RevertToParent, X.CurrentTime)
                connection.sync()
                screenshot(window, artifacts / "finance-initial.png")
                click(connection, window, *position(window, artifacts / "finance-initial.png", "Description"))
                type_text(connection, "Groceries")
                click(connection, window, *position(window, artifacts / "finance-amount.png", "Amount"))
                type_text(connection, "25")
                click(connection, window, *position(window, artifacts / "finance-add.png", "Add"))
                ledger = private / "data/surface-finance/transactions.json"
                items = wait_until(lambda: json.loads(ledger.read_text()) if ledger.exists() else None)
                assert items[0]["description"] == "Groceries" and items[0]["cents"] == 2500, items
                wait_until(lambda: any(row["text"].casefold() == "delete" for row in
                    words_after_screenshot(window, artifacts / "finance-saved.png")))
                click(connection, window, *position(window, artifacts / "finance-saved.png", "Delete"))
                wait_until(lambda: json.loads(ledger.read_text()) == [])
                screenshot(window, artifacts / "finance-deleted.png")
                print("Finance GUI: input, transaction persistence, totals and deletion passed")
                return

            app = launch(ROOT / "examples/todo/app.php")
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
            wait_until(lambda: any(row["text"].casefold() == "delete"
                for row in words_after_screenshot(window, artifacts / "added.png")))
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
            app = launch(ROOT / "examples/controls/app.php")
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
            _, volume_y = position(window, artifacts / "controls-settings.png", "35%")
            # NSH's slider fills its parent's content width (24pt padding).
            width = window.get_geometry().width - 48
            drag(connection, window, 24 + round(width * .35), volume_y + 32,
                 24 + round(width * .8))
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
            assert "Controls" in back_words and any("Open" in word for word in back_words), back_words
            print("NAVIGATION: returned to home")
            terminate(app)
            if runtime:
                app = launch(ROOT / "examples/nsh.php")
                window = wait_until(lambda: find_window("Surface NSH"))
                window.configure(x=0, y=0)
                window.set_input_focus(X.RevertToParent, X.CurrentTime)
                connection.sync()
                time.sleep(0.5)
                click(connection, window, *position(window, artifacts / "nsh-initial.png", "Native"))
                time.sleep(0.3)
                screenshot(window, artifacts / "nsh-pressed.png")
                assert "Pressed: 1" in " ".join(row["text"] for row in words(artifacts / "nsh-pressed.png"))
                click(connection, window, *position(window, artifacts / "nsh-pressed.png", "Native"))
                time.sleep(0.3)
                screenshot(window, artifacts / "nsh-pressed.png")
                assert "Pressed: 2" in " ".join(row["text"] for row in words(artifacts / "nsh-pressed.png"))
                click(connection, window, *position(window, artifacts / "nsh-pressed.png", "Platform"))
                time.sleep(0.5)
                screenshot(window, artifacts / "nsh-service.png")
                assert any(row["text"].casefold() == "linux" for row in words(artifacts / "nsh-service.png"))
                click(connection, window, *position(window, artifacts / "nsh-service.png", "Measure"))
                wait_until(lambda: re.search(r"Button width:\s*[1-9]\d* pt",
                    " ".join(row["text"] for row in words_after_screenshot(window, artifacts / "nsh-measure.png"))))
                click(connection, window, *position(window, artifacts / "nsh-measure.png", "Rendered"))
                wait_until(lambda: "Rendered 1" in " ".join(row["text"] for row in
                    words_after_screenshot(window, artifacts / "nsh-renderer.png")))
                print("NSH: generic Button and asynchronous native Platform.info callback")
                terminate(app)
                app = launch(ROOT / "examples/nsh-editor.php")
                window = wait_until(lambda: find_window("Surface Editor"))
                window.configure(x=0, y=0)
                window.set_input_focus(X.RevertToParent, X.CurrentTime)
                connection.sync()
                time.sleep(0.5)
                click(connection, window, *position(window, artifacts / "editor-initial.png", "Replace"))
                wait_until(lambda: "Editor updated" in " ".join(row["text"] for row in
                    words_after_screenshot(window, artifacts / "editor-updated.png")))
                click(connection, window, *position(window, artifacts / "editor-updated.png", "Read"))
                wait_until(lambda: "Read: Updated from PHP" in " ".join(row["text"] for row in
                    words_after_screenshot(window, artifacts / "editor-read.png")))
                print("NSH: native Editor component methods setValue and value")
                terminate(app)
                app = launch(ROOT / "examples/nsh-native.php")
                window = wait_until(lambda: find_window("Surface Native"))
                window.configure(x=0, y=0)
                window.set_input_focus(X.RevertToParent, X.CurrentTime)
                connection.sync()
                time.sleep(0.5)
                click(connection, window, *position(window, artifacts / "native-initial.png", "Create"))
                wait_until(lambda: "Native class count: 1" in " ".join(row["text"] for row in
                    words_after_screenshot(window, artifacts / "native-class.png")))
                click(connection, window, *position(window, artifacts / "native-class.png", "Animate"))
                wait_until(lambda: "Animation done" in " ".join(row["text"] for row in
                    words_after_screenshot(window, artifacts / "native-animation.png")))
                click(connection, window, *position(window, artifacts / "native-animation.png", "Play"))
                def motion_finished():
                    artifact = artifacts / "native-motion.png"
                    screenshot(window, artifact)
                    text = subprocess.check_output(["tesseract", str(artifact), "stdout"],
                                                   stderr=subprocess.DEVNULL, text=True)
                    return "Motion done" in text
                wait_until(motion_finished)
                print("NSH: native class construction, methods, animation and motion")
                terminate(app)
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
