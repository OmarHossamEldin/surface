#!/usr/bin/env python3
"""Verify real WebKit rendering, JavaScript, POST routing and PHP sessions."""

import json
import os
from pathlib import Path
import secrets
import shutil
import subprocess
import sys
import tempfile
import time

from Xlib import X, display, protocol
from gui import SDK, click, position, screenshot, terminate, type_text, verify_runtime, wait_until, words


ROOT = Path(__file__).resolve().parents[1]


def main():
    verify_runtime(SDK)
    artifacts = ROOT / ".surface/web-gui-test"
    artifacts.mkdir(parents=True, exist_ok=True)
    server = app = connection = None
    with tempfile.TemporaryDirectory(prefix="surface-web-gui-") as temporary:
        private = Path(temporary)
        project = private / "web-project"
        hybrid = "--hybrid" in sys.argv
        if hybrid:
            subprocess.run([SDK, "init", project, "--hybrid"], check=True)
        else:
            shutil.copytree(ROOT / "tests/fixtures/web", project)
            subprocess.run([SDK, "wrap", project, "--prepare"], check=True)
        config = json.loads((project / "surface.web.json").read_text())
        assert config["mode"] == ("hybrid" if hybrid else "web") and config["public"] == "public", config
        bundle = private / "bundle"
        subprocess.run([SDK, "build", project, bundle], check=True)
        shutil.rmtree(project)
        print("Web project detected:", config)
        number = next(n for n in range(90, 110)
                      if not Path(f"/tmp/.X11-unix/X{n}").exists()
                      and not Path(f"/tmp/.X{n}-lock").exists())
        name = f":{number}"
        authority = private / "Xauthority"
        authority.touch(mode=0o600)
        subprocess.run(["xauth", "-f", str(authority), "add", name, ".", secrets.token_hex(16)],
                       check=True)
        environment = {**os.environ, "DISPLAY": name, "XAUTHORITY": str(authority),
                       "GDK_BACKEND": "x11", "XDG_CACHE_HOME": str(private / "cache"),
                       "XDG_DATA_HOME": str(private / "data")}
        os.environ["XAUTHORITY"] = str(authority)
        with (artifacts / "xwayland.log").open("w") as server_log, \
                (artifacts / "app.log").open("w") as app_log:
            try:
                server = subprocess.Popen(
                    ["Xwayland", name, "-auth", str(authority), "-nolisten", "tcp",
                     "-noreset", "-geometry", "1024x768"],
                    stdout=server_log, stderr=subprocess.STDOUT,
                )
                wait_until(lambda: Path(f"/tmp/.X11-unix/X{number}").exists())
                connection = display.Display(name)
                app = subprocess.Popen([bundle / "surface"], env=environment,
                                       stdout=app_log, stderr=subprocess.STDOUT)

                def find_window():
                    for window in connection.screen().root.query_tree().children:
                        if window.get_wm_name() == config["title"]:
                            if window.get_attributes().map_state == X.IsViewable:
                                return window
                    return None

                window = wait_until(find_window, timeout=15)
                window.configure(x=0, y=0, width=960, height=700)
                window.set_input_focus(X.RevertToParent, X.CurrentTime)
                connection.sync()

                def visible(name, expected):
                    def check():
                        path = artifacts / f"{name}.png"
                        screenshot(window, path)
                        text = " ".join(row["text"] for row in words(path)).casefold()
                        return text if expected.casefold() in text else None
                    return wait_until(check, timeout=15)

                if hybrid:
                    print(visible("native", "Native screen"))
                    click(connection, window, *position(window, artifacts / "open.png", "website"))
                    print(visible("page", "Local PHP page"))
                    click(connection, window, *position(window, artifacts / "return.png", "Return"))
                    print(visible("returned", "Native screen"))
                    return
                print("WEBVIEW:", visible("initial", "frontend javascript ready"))
                x, y = position(window, artifacts / "initial.png", "Message")
                click(connection, window, x + 100, y + 42)
                time.sleep(0.4)
                type_text(connection, "surface test")
                # Assert the exact input via the server echo below. OCR can
                # discard text surrounded by the focused field's border.
                click(connection, window, *position(window, artifacts / "typed.png", "Save"))
                text = visible("submitted", "saved: surface test")
                assert "submissions: 1" in text, text
                print("POST + session:", text)
                # Exercise GTK shutdown rather than terminating WebKit mid-session.
                window.send_event(protocol.event.ClientMessage(
                    window=window, client_type=connection.intern_atom("WM_PROTOCOLS"),
                    data=(32, [connection.intern_atom("WM_DELETE_WINDOW"), X.CurrentTime, 0, 0, 0]),
                ))
                connection.flush()
                assert app.wait(timeout=10) == 0, f"Web Mode exited with {app.returncode}"
                print("Web Mode GUI integration tests passed")
            finally:
                if connection:
                    connection.close()
                terminate(app)
                terminate(server)


if __name__ == "__main__":
    main()
