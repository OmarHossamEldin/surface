"""Check authenticated compatibility negotiation against a packaged SDK."""
import http.client
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import time
from urllib.parse import urlsplit


def check(cli, project):
    server = subprocess.Popen([cli, "go", project, "--port", "0"], stdout=subprocess.PIPE, text=True)
    try:
        address = urlsplit(server.stdout.readline().strip().removeprefix("Surface Go: "))
        token = server.stdout.readline().strip().removeprefix("Pairing token: ")
        assert address.hostname == "127.0.0.1" and address.port and token

        def request(protocol=None, features=None, action="snapshot", authorized=True):
            headers = {"Authorization": "Bearer " + (token if authorized else "wrong")}
            if protocol:
                headers["Surface-Preview-Protocol"] = protocol
            if features:
                headers["Surface-Preview-Features"] = features
            connection = http.client.HTTPConnection(address.hostname, address.port, timeout=5)
            try:
                connection.request("POST", "/preview", json.dumps({"action": action}), headers)
                response = connection.getresponse()
                body = response.read()
                return response.status, response.getheader("Surface-Preview-Protocol"), (
                    json.loads(body) if response.status == 200 else None
                )
            finally:
                connection.close()

        assert request("9", authorized=False)[0] == 401
        assert request("9")[:2] == (426, "1")
        assert request()[2]["ok"]  # A protocol 1 client without feature headers.
        assert request("2, 1")[:2] == (200, "1")
        (project / "app.php").write_text("""<?php
require getenv('SURFACE_AUTOLOAD');
Surface\\Screen::keepAwake(true);
Surface\\App::run(fn() => new Surface\\Text('screen', Surface\\App::screen()?->breakpoint() ?? 'Starting'));
""")
        deadline = time.monotonic() + 5
        while time.monotonic() < deadline:
            reply = request("1", action="tick")[2]
            if not reply["ok"]:
                assert "Update Surface Go" in reply["error"] and "App::screen()" in reply["error"]
                break
            time.sleep(0.1)
        else:
            raise AssertionError("Reload did not identify the missing screen API")
        for _ in range(2):
            assert "Screen.keepAwake" in request("1", "adaptive-ui")[2]["error"]
        features = "adaptive-ui, window-controls"
        snapshot = request("1", features)[2]["snapshot"]
        assert snapshot["watchScreen"] is True
        assert snapshot["calls"][0]["method"] == "Screen.keepAwake"
        assert "calls" not in request("1", features)[2]["snapshot"]
        print("Preview: authentication, negotiation, legacy clients and live feature checks passed")
    finally:
        server.terminate()
        server.wait(timeout=10)


with tempfile.TemporaryDirectory() as workspace:
    project = Path(workspace)
    (project / "app.php").write_text("""<?php
require getenv('SURFACE_AUTOLOAD');
Surface\\App::run(new Surface\\Text('title', 'Hello'));
""")
    check(sys.argv[1], project)
