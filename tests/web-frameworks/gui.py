#!/usr/bin/env python3
"""Exercise real Laravel Blade and Symfony Twig through Surface Web Mode."""

import json
import os
from pathlib import Path
import secrets
import subprocess
import sys
import tempfile
import time

from Xlib import X, display

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "tests"))
from gui import SDK, click, position, screenshot, terminate, verify_runtime, wait_until, words

FIXTURES = ROOT / ".surface/web-framework-fixtures"


def main():
    verify_runtime(SDK)
    artifacts = ROOT / ".surface/web-framework-gui"
    artifacts.mkdir(parents=True, exist_ok=True)
    server = app = connection = None
    with tempfile.TemporaryDirectory(prefix="surface-framework-gui-") as temp:
        private = Path(temp)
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
        with (artifacts / "xwayland.log").open("w") as server_log:
            try:
                server = subprocess.Popen(
                    ["Xwayland", name, "-auth", str(authority), "-nolisten", "tcp",
                     "-noreset", "-geometry", "1024x768"],
                    stdout=server_log, stderr=subprocess.STDOUT,
                )
                wait_until(lambda: Path(f"/tmp/.X11-unix/X{number}").exists())
                connection = display.Display(name)
                for framework in ("laravel", "symfony"):
                    project = FIXTURES / framework
                    if not (project / "surface.web.json").exists():
                        subprocess.run([str(SDK), "wrap", str(project), "--prepare"], check=True)
                    config = json.loads((project / "surface.web.json").read_text())
                    assert config["framework"] == framework, config
                    with (artifacts / f"{framework}.log").open("w") as app_log:
                        bundle = private / framework
                        subprocess.run([SDK, "build", project, bundle], check=True)
                        app = subprocess.Popen([bundle / "surface"], env=environment,
                                               stdout=app_log, stderr=subprocess.STDOUT)

                        def find_window():
                            for window in connection.screen().root.query_tree().children:
                                if window.get_wm_name() == config["title"]:
                                    if window.get_attributes().map_state == X.IsViewable:
                                        return window
                            return None

                        window = wait_until(find_window, timeout=15)
                        window.configure(x=0, y=0)
                        window.set_input_focus(X.RevertToParent, X.CurrentTime)
                        connection.sync()

                        def rendered(count):
                            path = artifacts / f"{framework}-{count}.png"
                            def check():
                                screenshot(window, path)
                                text = " ".join(row["text"] for row in words(path))
                                return text if f"Count: {count}" in text else None
                            return wait_until(check, timeout=15)

                        print(f"{framework}: {rendered(0)}")
                        for count in (1, 2):
                            click(connection, window, *position(
                                window, artifacts / f"{framework}-{count - 1}.png", "Increment"))
                            print(f"{framework}: {rendered(count)}")
                        if framework == "laravel":
                            path = artifacts / "livewire.png"
                            click(connection, window, *position(window, path, "Advance"))
                            def updated():
                                screenshot(window, path)
                                text = " ".join(row["text"] for row in words(path))
                                return text if "Livewire: 1" in text and "Count: 2" in text else None
                            print(wait_until(updated, timeout=15))
                        terminate(app)
                        app = None
                print("Laravel Blade and Symfony Twig WebView GUI tests passed")
            finally:
                if connection:
                    connection.close()
                terminate(app)
                terminate(server)


if __name__ == "__main__":
    main()
