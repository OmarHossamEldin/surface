#!/usr/bin/env python3
"""Restart a development application when its source files change."""

import argparse
import json
import os
from pathlib import Path
import signal
import subprocess
import tempfile
import time


IGNORED = {".git", ".surface", "vendor", "node_modules", "target", "dist", "storage", "__pycache__"}
INTERVAL = 0.35


def snapshot(project):
    roots = {project}
    config = project / "surface.web.json"
    if config.is_file():
        try:
            source = json.loads(config.read_text()).get("source", ".")
            roots.add((project / source).resolve())
        except (OSError, ValueError, TypeError, AttributeError):
            pass
    files = {}
    for root in roots:
        for directory, folders, names in os.walk(root):
            path = Path(directory)
            folders[:] = [name for name in folders if name not in IGNORED
                          and not (path == root / "var" and name in {"cache", "log", "sessions"})
                          and not (path == root / "bootstrap" and name == "cache")]
            for name in names:
                file = path / name
                if file.is_symlink() or name.endswith((".log", ".sqlite", ".sqlite3", ".tmp", "~")):
                    continue
                try:
                    stat = file.stat()
                    files[file] = (stat.st_mtime_ns, stat.st_size)
                except OSError:
                    pass
    return files


def stop(process):
    if process is None or process.poll() is not None:
        return
    if os.name == "nt":
        subprocess.run(["taskkill", "/PID", str(process.pid), "/T", "/F"],
                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    else:
        try:
            os.killpg(process.pid, signal.SIGTERM)
        except ProcessLookupError:
            return
    try:
        process.wait(timeout=4)
    except subprocess.TimeoutExpired:
        if os.name == "nt":
            process.kill()
        else:
            os.killpg(process.pid, signal.SIGKILL)
        process.wait()


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("project", type=Path)
    parser.add_argument("--deploy", action="store_true")
    parser.add_argument("command", nargs=argparse.REMAINDER)
    args = parser.parse_args()
    project = args.project.resolve()
    command = args.command
    # REMAINDER includes the argument separator on some Python versions.
    if command and command[0] == "--":
        command = command[1:]
    if not command or not project.is_dir():
        parser.error("Expected a project directory and launch command")
    if not (project / "app.php").is_file() and not (project / "surface.web.json").is_file():
        parser.error("Project must contain app.php or surface.web.json")

    state = None
    environment = os.environ.copy()
    config = project / "surface.web.json"
    try:
        native_ui = not config.is_file() or json.loads(config.read_text()).get("mode") == "hybrid"
    except (OSError, ValueError, AttributeError):
        native_ui = False
    if not args.deploy and native_ui:
        state = tempfile.TemporaryDirectory(prefix="surface-reload-")
        environment["SURFACE_RELOAD_STATE_FILE"] = str(Path(state.name) / "signals.json")
    else:
        environment.pop("SURFACE_RELOAD_STATE_FILE", None)

    def launch():
        options = {"creationflags": subprocess.CREATE_NEW_PROCESS_GROUP} if os.name == "nt" else {"start_new_session": True}
        return subprocess.Popen(command, env=environment, **options)

    previous = snapshot(project)
    def interrupted(_signum, _frame):
        raise KeyboardInterrupt

    signal.signal(signal.SIGTERM, interrupted)
    print("SurfacePHP live reload enabled. Ctrl+C to stop.", flush=True)
    process = None
    try:
        process = launch()
        while True:
            time.sleep(INTERVAL)
            current = snapshot(project)
            if current != previous:
                # Coalesce editor atomic saves and changes to related files.
                while True:
                    time.sleep(INTERVAL)
                    settled = snapshot(project)
                    if settled == current:
                        break
                    current = settled
                previous = current
                print("Source changed; reloading application...", flush=True)
                stop(process)
                process = launch()
            elif process is not None and process.poll() is not None:
                if process.returncode == 0 and not args.deploy:
                    return 0
                if process.returncode != 0:
                    print("Application exited with an error; waiting for source changes.", flush=True)
                process = None
    except KeyboardInterrupt:
        return 130
    finally:
        stop(process)
        if state is not None:
            state.cleanup()


if __name__ == "__main__":
    raise SystemExit(main())
