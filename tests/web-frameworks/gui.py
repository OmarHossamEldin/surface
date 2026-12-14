#!/usr/bin/env python3
"""Exercise real Laravel Blade and Symfony Twig through Surface Web Mode."""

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

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "tests"))
from gui import SDK, click, position, screenshot, terminate, type_text, verify_runtime, wait_until, words

FIXTURES = ROOT / ".surface/web-framework-fixtures"


def main():
    verify_runtime(SDK)
    artifacts = ROOT / ".surface/web-framework-gui"
    artifacts.mkdir(parents=True, exist_ok=True)
    server = app = connection = None
    with tempfile.TemporaryDirectory(prefix="surface-framework-gui-") as temp:
        private = Path(temp)
        downloads = private / "Downloads"
        downloads.mkdir()
        config_dir = private / "config"
        config_dir.mkdir()
        (config_dir / "user-dirs.dirs").write_text(f'XDG_DOWNLOAD_DIR="{downloads}"\n')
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
                       "XDG_DATA_HOME": str(private / "data"), "XDG_CONFIG_HOME": str(config_dir),
                       "HOME": str(private)}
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
                        if os.environ.get("SURFACE_WEB_TEST_BIN"):
                            shutil.copy2(os.environ["SURFACE_WEB_TEST_BIN"], bundle / "surface-web.bin")
                        shutil.copy2(Path(__file__).with_name("upload.js"), bundle / "app/public/upload.js")
                        template = "resources/views/welcome.blade.php" if framework == "laravel" else "templates/welcome.html.twig"
                        page = bundle / "app" / template
                        page.write_text(page.read_text().replace("</body>", '<script src="/upload.js"></script></body>'))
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

                        assert "Fresh profile" in rendered(0), "Cookie leaked from another app"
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
                        def close_window():
                            window.send_event(protocol.event.ClientMessage(
                                window=window, client_type=connection.intern_atom("WM_PROTOCOLS"),
                                data=(32, [connection.intern_atom("WM_DELETE_WINDOW"), X.CurrentTime, 0, 0, 0]),
                            ))
                            connection.flush()
                            assert app.wait(timeout=10) == 0

                        def visible(expected):
                            path = artifacts / f"{framework}-state.png"
                            def check():
                                screenshot(window, path)
                                text = " ".join(row["text"] for row in words(path))
                                return text if expected.casefold().replace(" ", "") in text.casefold().replace(" ", "") else None
                            return wait_until(check, timeout=15)

                        def press(label):
                            click(connection, window, *position(window, artifacts / f"{framework}-action.png", label))

                        press("Passcode")
                        time.sleep(0.25)
                        type_text(connection, "1234")
                        press("Login")
                        visible("Alice")
                        close_window()
                        app = subprocess.Popen([bundle / "surface"], env=environment,
                                               stdout=app_log, stderr=subprocess.STDOUT)
                        window = wait_until(find_window, timeout=15)
                        window.configure(x=0, y=0)
                        window.set_input_focus(X.RevertToParent, X.CurrentTime)
                        connection.sync()
                        restored = rendered(2)
                        assert "Alice" in restored and "Restored profile" in restored, restored
                        press("Increment")
                        assert "Alice" in rendered(3)
                        print(f"{framework}: login, restart and CSRF passed", flush=True)
                        press("Draft")
                        time.sleep(0.25)  # WebKit forwards focus to its web process asynchronously.
                        draft = ""
                        for chunk in ["sur", "face", "php"]:
                            type_text(connection, chunk)
                            draft += chunk
                            visible(f"Preview: {draft}")
                        press("Save")
                        visible("Saved: surfacephp")
                        print(f"{framework}: live input and redirect passed", flush=True)
                        press("Verify")
                        visible("Uploads passed")
                        print(f"{framework}: small and 16 MiB uploads passed", flush=True)
                        press("Export")
                        csv = downloads / f"{framework}.csv"
                        wait_until(lambda: csv.exists() and csv.read_bytes() == b"user,count\nAlice,3\n")
                        print(f"{framework}: CSV download passed", flush=True)
                        press("Report")
                        pdf = downloads / f"{framework}.pdf"
                        wait_until(lambda: pdf.exists() and pdf.read_bytes().endswith(b"%%EOF\n"))
                        assert "Count: 3" in subprocess.check_output(["pdftotext", pdf, "-"], text=True)
                        print(f"{framework}: PDF download passed", flush=True)
                        close_window()
                        app = None
                print("Laravel Blade and Symfony Twig WebView GUI tests passed")
            finally:
                if connection:
                    connection.close()
                terminate(app)
                terminate(server)


if __name__ == "__main__":
    main()
