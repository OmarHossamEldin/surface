#!/usr/bin/env python3
"""Surface Go development server: authenticated snapshots and UI events."""

import argparse
import importlib.util
import json
import os
from pathlib import Path
import secrets
import signal
import shutil
import subprocess
import tempfile
import threading
import time
import sys
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlencode


ROOT = Path(__file__).resolve().parent
MAX_MESSAGE = 8 * 1024 * 1024
PROTOCOLS = ("1",)
SDK_VERSION = (ROOT / "sdk-version").read_text().strip() if (ROOT / "sdk-version").is_file() else "development"


def negotiate(offered):
    versions = {v.strip() for v in offered.split(",")}
    return next((version for version in PROTOCOLS if version in versions), None)


def requirements(snapshot):
    """Only require extensions explicitly used by this app, including after reload."""
    required = {}
    for flag in ("safeArea", "avoidKeyboard", "autoScale", "watchScreen"):
        if flag in snapshot:
            required["adaptive-ui"] = "App::screen()" if flag == "watchScreen" else flag
    for call in snapshot.get("calls", []):
        method = call.get("method", "")
        if method.startswith("Screen."):
            required["window-controls"] = method
    pending = [snapshot.get("root")]
    while pending:
        node = pending.pop()
        if not isinstance(node, dict):
            continue
        pending.extend(node.get("children", []))
        props = node.get("props", {})
        if not isinstance(props, dict) or not props.get("component"):
            continue
        if props["component"] in ("View", "NavPage", "Dialog"):
            for name in props.get("events", []):
                if name in ("backProgress", "backPress", "dismiss"):
                    required["navigation-events"] = name
            for key in props.get("attributes", {}):
                if key in ("statusBar", "supportedOrientations", "popOnBack", "popOnSwipe"):
                    required["navigation-events"] = key
        for key in props.get("attributes", {}):
            if key in ("accessible", "accessibilityLabel", "accessibilityHint", "accessibilityElementsHidden",
                       "accessibilityRole", "accessibilityState", "accessibilityLiveRegion", "accessibilityDescription"):
                required["accessibility"] = key
    return required


def check_client(result, offered):
    if not result.get("ok") or not result.get("snapshot"):
        return result
    features = {name.strip() for name in offered.split(",")}
    for feature, api in requirements(result["snapshot"]).items():
        if feature not in features:
            return {"ok": False, "error": f"Update Surface Go: this app uses {api} ({feature}), "
                    f"which the connected client does not support. SDK: {SDK_VERSION}."}
    return result


def log(level, message):
    # Keep remote text on one line and prevent terminal control sequences.
    text = "".join(char if char.isprintable() else " " for char in str(message))
    print(f"[Surface Go] {level}: {text[:2000]}", file=sys.stderr, flush=True)


watch_spec = importlib.util.spec_from_file_location("watch_project", ROOT / "watch-project.py")
watch = importlib.util.module_from_spec(watch_spec)
watch_spec.loader.exec_module(watch)


class Preview:
    def __init__(self, project, php, state):
        self.project = project
        self.php = php
        self.state = state
        self.process = None
        self.files = None
        self.lock = threading.Lock()
        self.last_scan = 0
        self.pending_calls = {}
        self.screen = None
        self.blocked = None

    def stop(self):
        if self.process is not None:
            watch.stop(self.process)
            self.process = None

    def read(self):
        line = self.process.stdout.readline(MAX_MESSAGE + 1)
        if not line or len(line) > MAX_MESSAGE:
            self.stop()
            raise RuntimeError("PHP preview worker exited or returned an oversized response")
        response = json.loads(line)
        snapshot = response.get("snapshot")
        if isinstance(snapshot, dict):
            for call in snapshot.get("calls", []):
                if call.get("method") == "Preview.plugin":
                    plugin, operation, _ = call["arguments"]
                    self.pending_calls[call["id"]] = f"{plugin}.{operation}"
                    log("INFO", f"{plugin}.{operation} requested")
                elif call.get("method", "").startswith("Screen."):
                    self.pending_calls[call["id"]] = call["method"]
        return response

    def start(self, files):
        self.stop()
        self.blocked = None
        self.pending_calls.clear()
        env = {**os.environ, "SURFACE_RELOAD_STATE_FILE": str(self.state), "SURFACE_PREVIEW_HOST": "1"}
        options = {"creationflags": subprocess.CREATE_NEW_PROCESS_GROUP} if os.name == "nt" else {"start_new_session": True}
        self.process = subprocess.Popen(
            [str(self.php), str(ROOT / "preview-worker.php"), str(self.project / "app.php")],
            cwd=self.project, env=env, stdin=subprocess.PIPE, stdout=subprocess.PIPE,
            **options,
        )
        response = self.read()
        # A fresh PHP worker needs the last geometry even if the phone didn't rotate.
        if self.screen is not None and (response.get("snapshot") or {}).get("watchScreen"):
            initial_calls = response["snapshot"].get("calls", [])
            response = self.exchange({"action": "event", "id": "", "event": "__screen", "value": self.screen})
            if initial_calls and response.get("ok"):
                response["snapshot"].setdefault("calls", [])[:0] = initial_calls
        self.files = files
        return response

    def exchange(self, body):
        self.process.stdin.write(json.dumps(body).encode() + b"\n")
        self.process.stdin.flush()
        return self.read()

    def request(self, body, features):
        with self.lock:
            response = self.next_response(body)
            result = check_client(response, features)
            # PHP drains queued calls when serializing. Keep an incompatible frame
            # until a capable client receives it or the project is reloaded.
            self.blocked = response if result is not response else None
            return result

    def next_response(self, body):
        unavailable = self.process is None or self.process.poll() is not None
        if body["action"] in ("snapshot", "tick") and (unavailable or time.monotonic() - self.last_scan >= watch.INTERVAL):
            self.last_scan = time.monotonic()
            files = watch.snapshot(self.project)
            if files != self.files or unavailable:
                return self.start(files)
        if unavailable:
            raise RuntimeError("Preview worker is restarting; wait for the next refresh")
        if self.blocked is not None:
            return self.blocked
        if body["action"] == "event":
            if body.get("event") == "__service_result":
                result = body.get("value")
                if isinstance(result, dict) and isinstance(result.get("id"), str):
                    name = self.pending_calls.pop(result["id"], None)
                    if name is not None:
                        if result.get("ok") is True:
                            outcome = "completed" if name.startswith("Screen.") or result.get("value") not in (None, False) else "returned no result or was declined"
                            log("INFO", f"{name} {outcome}")
                        else:
                            log("ERROR", f"{name}: {result.get('error', 'Unknown error')}")
        response = self.exchange(body)
        if (body.get("action") == "event" and body.get("event") == "__screen"
                and body.get("id") == "" and response.get("ok") is True):
            self.screen = body.get("value")
        return response


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("project", nargs="?", type=Path, default=Path("."))
    parser.add_argument("--host", default="127.0.0.1")
    parser.add_argument("--port", type=int, default=8765)
    args = parser.parse_args()
    project = args.project.resolve()
    if not (project / "app.php").is_file():
        parser.error("Surface Go requires a native project containing app.php")
    php = next((path for path in (ROOT / "php.bin", ROOT / "php.exe",
                                 ROOT / "Surface.app/Contents/MacOS/php") if path.is_file()), ROOT / "php.bin")
    if not php.is_file():
        parser.error("The SDK PHP executable is missing")
    autoload = ROOT / "sdk/autoload.php"
    if not autoload.is_file():
        autoload = ROOT / "Surface.app/Contents/Resources/sdk/autoload.php"
    os.environ["SURFACE_AUTOLOAD"] = str(autoload)
    if os.name == "nt":
        os.environ["PHPRC"] = str(ROOT / "php.ini")
        os.environ["SURFACE_PHP_EXTENSION_DIR"] = str(ROOT / "ext")
    token = secrets.token_urlsafe(32)

    with tempfile.TemporaryDirectory(prefix="surface-go-") as state:
        preview = Preview(project, php, Path(state) / "signals.json")

        class Handler(BaseHTTPRequestHandler):
            def log_message(self, format, *args):
                pass

            def do_POST(self):
                if self.path != "/preview":
                    self.send_error(404)
                    return
                supplied = self.headers.get("Authorization", "")
                if not supplied.isascii() or not secrets.compare_digest(supplied, "Bearer " + token):
                    self.send_error(401)
                    return
                protocol = negotiate(self.headers.get("Surface-Preview-Protocol", "1"))
                if protocol is None:
                    self.send_response(426)
                    self.send_header("Surface-Preview-Protocol", PROTOCOLS[0])
                    self.send_header("Content-Length", "0")
                    self.end_headers()
                    return
                try:
                    length = int(self.headers.get("Content-Length", "0"))
                    if not 0 < length <= MAX_MESSAGE:
                        raise ValueError("Invalid preview request length")
                    body = json.loads(self.rfile.read(length))
                    if not isinstance(body, dict) or body.get("action") not in ("snapshot", "tick", "event"):
                        raise ValueError("Invalid preview action")
                    if body["action"] == "event" and (not isinstance(body.get("id"), str) or not isinstance(body.get("event"), str)):
                        raise ValueError("Invalid preview event")
                    started = time.monotonic()
                    result = preview.request(body, self.headers.get("Surface-Preview-Features", ""))
                    if os.environ.get("SURFACE_PREVIEW_TRACE") == "1":
                        log("INFO", f"{body['action']} response in {time.monotonic() - started:.3f}s")
                except (ValueError, OSError, RuntimeError) as error:
                    result = {"ok": False, "error": str(error)}
                if not result.get("ok"):
                    log("ERROR", result.get("error", "Unknown preview error"))
                encoded = json.dumps(result, ensure_ascii=False).encode()
                self.send_response(200)
                self.send_header("Surface-Preview-Protocol", protocol)
                self.send_header("Surface-SDK-Version", SDK_VERSION)
                self.send_header("Content-Type", "application/json")
                self.send_header("Cache-Control", "no-store")
                self.send_header("Content-Length", str(len(encoded)))
                self.end_headers()
                try:
                    self.wfile.write(encoded)
                except OSError:
                    pass

        server = ThreadingHTTPServer((args.host, args.port), Handler)
        server.daemon_threads = True
        print(f"Surface Go: http://{args.host}:{server.server_port}", flush=True)
        print(f"Pairing token: {token}", flush=True)
        pairing = "surfacego://connect?" + urlencode({
            "server": f"http://{args.host}:{server.server_port}",
            "token": token,
        })
        if shutil.which("qrencode"):
            subprocess.run(["qrencode", "-t", "ANSIUTF8", "-m", "2", pairing], check=False)
        else:
            print(f"Pairing URI: {pairing}", flush=True)
        if args.host == "127.0.0.1":
            print(f"Android USB: adb reverse tcp:{server.server_port} tcp:{server.server_port}", flush=True)
        else:
            print("Use only a trusted development network. Preview traffic is not encrypted.", flush=True)
        def interrupted(_signum, _frame):
            raise KeyboardInterrupt

        signal.signal(signal.SIGTERM, interrupted)
        try:
            server.serve_forever()
        except KeyboardInterrupt:
            pass
        finally:
            server.server_close()
            preview.stop()


if __name__ == "__main__":
    main()
