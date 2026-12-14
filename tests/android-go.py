#!/usr/bin/env python3
"""Pair Surface Go over ADB and verify live native rendering and reload."""

import argparse
import csv
import io
import os
import signal
from pathlib import Path
import subprocess
import tempfile
import time


ROOT = Path(__file__).resolve().parents[1]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--serial", required=True)
    parser.add_argument("--port", type=int, default=5038)
    parser.add_argument("--apk", type=Path, required=True)
    parser.add_argument("--artifacts", type=Path, required=True)
    args = parser.parse_args()
    args.artifacts.mkdir(parents=True, exist_ok=True)

    def adb(*command, binary=False):
        return subprocess.check_output(["adb", "-P", str(args.port), "-s", args.serial, *command],
                                       text=not binary)

    def wait_text(expected, name, tap=None):
        path = args.artifacts / f"{name}.png"
        deadline = time.monotonic() + 30
        while time.monotonic() < deadline:
            path.write_bytes(adb("exec-out", "screencap", "-p", binary=True))
            raw = subprocess.check_output(["tesseract", str(path), "stdout", "--psm", "11", "tsv"],
                                          text=True, stderr=subprocess.DEVNULL)
            rows = list(csv.DictReader(io.StringIO(raw), delimiter="\t"))
            text = " ".join(row["text"] for row in rows if row.get("text"))
            if expected.casefold() in text.casefold():
                if tap is None:
                    return
                if isinstance(tap, float):
                    width, height = map(int, subprocess.check_output(
                        ["identify", "-format", "%w %h", str(path)], text=True
                    ).split())
                    adb("shell", "input", "tap", str(width // 4), str(round(height * tap)))
                    return
                word, offset = tap if isinstance(tap, tuple) else (tap, 0)
                for row in reversed(rows):
                    if row["text"].casefold() == word.casefold():
                        adb("shell", "input", "tap", str(int(row["left"]) + int(row["width"]) // 2),
                            str(int(row["top"]) + int(row["height"]) // 2 + offset))
                        return
            time.sleep(0.4)
        (args.artifacts / f"{name}-windows.txt").write_text(adb("shell", "dumpsys", "window", "windows"))
        (args.artifacts / f"{name}-camera.txt").write_text(adb("shell", "dumpsys", "media.camera"))
        raise RuntimeError(f"{expected!r} not found: {text}")

    with tempfile.TemporaryDirectory(prefix="surface-go-test-") as directory:
        entry = Path(directory) / "app.php"
        source = """<?php
require getenv('SURFACE_AUTOLOAD');
file_put_contents(__DIR__.'/worker.tmp', (string) getmypid());
$restarted = is_file(__DIR__.'/restart.tmp');
$count = new Surface\\Signal(0);
$version = new Surface\\Signal('Checking', key: false);
Surface\\SystemWindow::brightness(0.4);
Surface\\Native::request('force_update', 'check', ['minimum' => 1])->then(
    static function ($result) use ($version): void {
        if ($result['installed'] >= 1 && !$result['required']) $version->value = 'Build verified';
    },
);
Surface\\App::run(fn () => new Surface\\Column('root', [
    new Surface\\Text('title', 'Remote counter'),
    new Surface\\Text('count', 'Count: '.$count->get()),
    new Surface\\Button('increment', 'Increment', fn () => $count->value++),
    new Surface\\Text('version', $version->get()),
    new Surface\\Text('worker', $restarted ? 'Worker restarted' : 'Worker ready'),
    new Surface\\Text('screen', Surface\\App::screen()?->breakpoint() ?? 'Measuring'),
], padding: 24, spacing: 12));
"""
        entry.write_text(source)
        sdk = Path(os.environ.get("SURFACE_SDK", ROOT / "dist/surface-sdk-dev/surface")).resolve()
        pid = ""
        server = subprocess.Popen([str(sdk), "go", directory], stdout=subprocess.PIPE, text=True)
        try:
            address = server.stdout.readline().strip()
            token = server.stdout.readline().strip().removeprefix("Pairing token: ")
            assert address == "Surface Go: http://127.0.0.1:8765" and len(token) == 43
            adb("reverse", "tcp:8765", "tcp:8765")
            adb("install", "-r", str(args.apk.resolve()))
            adb("shell", "pm", "grant", "dev.surfacephp.go", "android.permission.CAMERA")
            adb("shell", "am", "force-stop", "dev.surfacephp.go")
            adb("shell", "am", "start", "-W", "-n", "dev.surfacephp.go/dev.surfacephp.app.SurfaceActivity")
            pid = adb("shell", "pidof", "dev.surfacephp.go").strip()
            wait_text("Surface Go", "pairing")
            # The white-on-black scan label is unreliable in sparse OCR.
            wait_text("Enter server manually", "scanner-button", ("server", -130))
            wait_text("Cancel", "scanner-open")
            adb("shell", "input", "keyevent", "4")
            wait_text("Enter server manually", "scanner-cancelled")
            wait_text("Settings", "settings-navigation", "Settings")
            wait_text("Appearance", "settings")
            wait_text("Home", "home-navigation", "Home")
            wait_text("Enter server manually", "manual-navigation", "manually")
            wait_text("Pairing token", "manual", ("token", 100))
            time.sleep(0.5)  # Let the IME finish opening before injecting key events.
            # Avoid dropping characters when Android batches shifted key events.
            for character in token:
                adb("shell", "input", "text", character)
                time.sleep(0.05)
            adb("shell", "input", "keyevent", "4")
            time.sleep(0.8)
            wait_text("Back to Home", "token", ("Back", -125))
            wait_text("compact", "measured")
            assert "sbrt=0.4" in adb("shell", "dumpsys", "window", "windows")
            wait_text("Count: 0", "connected", ("Count:", 120))
            wait_text("Count: 1", "incremented")
            wait_text("Build verified", "plugin")
            entry.write_text(source.replace("Remote counter", "Updated counter"))
            wait_text("Updated counter", "reloaded")
            wait_text("compact", "reloaded-screen")
            wait_text("Count: 1", "preserved")
            adb("reverse", "--remove", "tcp:8765")
            try:
                wait_text("Reconnecting", "offline")
                entry.write_text(source.replace("Remote counter", "Recovered counter"))
            finally:
                adb("reverse", "tcp:8765", "tcp:8765")
            wait_text("Recovered counter", "reconnected")
            wait_text("Count: 1", "recovered-state")
            wait_text("Worker ready", "worker-ready")
            worker = Path(directory) / "worker.tmp"
            original = int(worker.read_text())
            (Path(directory) / "restart.tmp").touch()
            os.kill(original, signal.SIGTERM)
            wait_text("Worker restarted", "worker-restarted")
            assert int(worker.read_text()) != original
            wait_text("Build verified", "worker-plugin")
            wait_text("compact", "restarted-screen")
            wait_text("Count: 1", "worker-state", ("Count:", 120))
            wait_text("Count: 2", "worker-interactive")
            wait_text("Home", "return-navigation", "Home")
            wait_text("Recently opened", "returned")
            assert "sbrt=0.4" not in adb("shell", "dumpsys", "window", "windows")
            print("Surface Go: scanner, pairing, native events, reload, reconnect and worker restart passed")
        finally:
            adb("reverse", "--remove", "tcp:8765")
            server.terminate()
            server.wait(timeout=10)
            if pid.isdigit():
                (args.artifacts / "logcat.txt").write_text(adb("logcat", "-d", "--pid", pid))


if __name__ == "__main__":
    main()
