"""Pair a disposable simulator copy of Surface Go with a real local PHP worker."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import time


def sim(*args, **kwargs):
    return subprocess.check_output(["xcrun", "simctl", *args], text=True, **kwargs)


def preview(bundle, device, work):
    sdk = work / "sdk"
    sdk.mkdir()
    (sdk / "sdk").symlink_to(Path.cwd())
    (sdk / "php.bin").symlink_to(shutil.which("php"))
    for script in ("preview-server.py", "preview-worker.php", "watch-project.py"):
        shutil.copy2(Path("scripts") / script, sdk)
    project = work / "project"
    project.mkdir()
    source = r"""<?php
require getenv('SURFACE_AUTOLOAD');
use Surface\{App, Nsh, Signal, Text};
$count = new Signal(0, key: 'generation');
$count->value++;
$os = new Signal('waiting', key: false);
Nsh::call('Platform.info', [], static function ($info, $error) use ($os): void {
    $os->set($error ?? $info['os']);
});
App::run(static function () use ($count, $os) {
    $screen = App::screen();
    $label = 'Connected';
    if ($screen && $screen->safeArea['top'] > 0 && $os->get() === 'ios') {
        file_put_contents(__DIR__.'/result.tmp', "$label {$count->value} ".$screen->breakpoint());
    }
    return new Text('status', "$label {$count->value} ".$os->get(), class: 'text-xl p-4');
});
"""
    entry = project / "app.php"
    entry.write_text(source)
    server = subprocess.Popen([sys.executable, sdk / "preview-server.py", project, "--port", "0"],
                              stdout=subprocess.PIPE, text=True)
    try:
        url = server.stdout.readline().strip().removeprefix("Surface Go: ")
        token = server.stdout.readline().strip().removeprefix("Pairing token: ")
        assert url.startswith("http://127.0.0.1:") and len(token) == 43
        # Use the launcher's actual Connect callback. Only the test copy gets
        # these inputs; credentials never enter the application archive.
        launcher = bundle / "surface-app/app/project/app.php"
        shutil.copy2("apps/surface-go/app.php", launcher)
        with launcher.open("a") as handle:
            handle.write("""
$manual->set(true);
$address->set(getenv('GO_TEST_URL'));
$token->set(getenv('GO_TEST_TOKEN'));
$connect();
""")
        subprocess.run(["codesign", "--force", "--sign", "-", bundle], check=True)
        sim("install", device, bundle)
        sim("launch", device, "dev.surfacephp.go", env={
            **os.environ, "SIMCTL_CHILD_GO_TEST_URL": url, "SIMCTL_CHILD_GO_TEST_TOKEN": token,
        })
        for label, expected in (("connected", "Connected 1 compact"), ("reload", "Reloaded 2 compact")):
            if label == "reload":
                update = project / "update.tmp"
                update.write_text(source.replace("Connected", "Reloaded"))
                update.replace(entry)
            result = project / "result.tmp"
            deadline = time.monotonic() + 45
            while time.monotonic() < deadline:
                if result.exists() and result.read_text() == expected:
                    break
                time.sleep(0.25)
            time.sleep(1)
            sim("io", device, "screenshot", f"artifacts/{label}.png")
            actual = result.read_text() if result.exists() else "no iOS response"
            assert actual == expected, actual
            print(expected, flush=True)
    finally:
        server.terminate()
        server.wait(timeout=10)


if __name__ == "__main__":
    Path("artifacts").mkdir(exist_ok=True)
    devices = json.loads(sim("list", "devices", "available", "-j"))["devices"]
    phone = next(d["udid"] for runtime in reversed(list(devices)) if "iOS" in runtime
                 for d in devices[runtime] if d["name"].startswith("iPhone") and d["isAvailable"])
    try:
        sim("bootstatus", phone, "-b")
        with tempfile.TemporaryDirectory() as temp:
            preview(Path(sys.argv[1]).resolve(), phone, Path(temp))
    finally:
        sim("shutdown", phone)
