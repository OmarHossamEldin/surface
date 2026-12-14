"""Test the shared Surface router with a disposable system WebView host."""
import os
from pathlib import Path
import secrets
import socket
import subprocess
import sys
import tempfile
import time

root = Path(__file__).resolve().parents[2]
public = root / "tests/fixtures/web/public"
with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as temp:
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        host = f"127.0.0.1:{sock.getsockname()[1]}"
    token = secrets.token_hex(32)
    server = subprocess.Popen([
        "php", "-n", "-d", f'session.save_path="{Path(temp).as_posix()}"', "-S", host, "-t", public,
        root / "runtime/web-router.php",
    ], env={**os.environ, "SURFACE_WEB_HOST": host, "SURFACE_WEB_TOKEN": token,
            "SURFACE_WEB_ENTRY": str(public / "index.php"), "SURFACE_WEB_PUBLIC": str(public)})
    try:
        for _ in range(100):
            if server.poll() is not None:
                raise RuntimeError("PHP server stopped")
            try:
                with socket.create_connection(("127.0.0.1", int(host.split(":")[1])), timeout=1):
                    break
            except OSError:
                time.sleep(0.1)
        subprocess.run(sys.argv[1:], check=True, timeout=90, env={
            **os.environ, "SURFACE_TEST_URL": f"http://{host}/__surface_launch/{token}",
            "SURFACE_TEST_PROFILE": temp,
            "SURFACE_TEST_SCRIPT": Path(__file__).with_name("desktop.js").read_text(),
        })
    finally:
        server.terminate()
        server.wait(timeout=10)
