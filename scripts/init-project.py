#!/usr/bin/env python3
"""Interactive or flag-based project setup."""
import argparse
from pathlib import Path
import subprocess
import sys


def ask(label, default=None):
    suffix = f" [{default}]" if default else ""
    return input(f"{label}{suffix}: ").strip() or default


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("directory", nargs="?")
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument("--mode", choices=("native", "web", "hybrid"))
    modes.add_argument("--hybrid", dest="mode", action="store_const", const="hybrid")
    modes.add_argument("--native", dest="mode", action="store_const", const="native")
    modes.add_argument("--web", dest="mode", action="store_const", const="web")
    parser.add_argument("--source")
    parser.add_argument("--title")
    parser.add_argument("--build-assets", action="store_true")
    args = parser.parse_args()
    root = Path(__file__).resolve().parent
    cli = root / "surface"
    mode = args.mode
    if mode is None:
        print("1. Native App — PHP components and GPU rendering\n2. Web App — an existing PHP website\n3. Hybrid App — native screens and a local PHP website")
        candidate = Path(args.source or args.directory or ".").expanduser()
        existing_web = (candidate / "public/index.php").is_file() or (candidate / "index.php").is_file()
        choice = ask("Application mode", "2" if existing_web else "1")
        mode = {"1": "native", "2": "web", "3": "hybrid"}.get(choice)
        if mode is None:
            raise ValueError("Choose 1, 2 or 3")
    if mode == "hybrid":
        import shutil
        if args.source or args.build_assets or args.title:
            raise ValueError("Hybrid setup takes a new directory only")
        destination = Path(args.directory or "my-hybrid-app").expanduser().resolve()
        subprocess.run([str(cli), "new", str(destination)], check=True)
        shutil.copytree(root / "templates/hybrid", destination, dirs_exist_ok=True)
        return
    if mode == "native":
        destination = args.directory or ("my-app" if args.mode else ask("Application directory", "my-app"))
        subprocess.run([str(cli), "new", destination], check=True)
        return
    source_name = args.source or args.directory or "."
    if args.mode is None and args.source is None:
        source_name = ask("PHP website directory", source_name)
    source = Path(source_name).expanduser().resolve()
    if not source.is_dir():
        raise ValueError(f"Website directory does not exist: {source}")
    destination_name = args.directory or (str(source) if args.mode else ask("Surface project directory", str(source)))
    destination = Path(destination_name).expanduser().resolve()
    title = args.title or (ask("Application name", source.name) if args.mode is None else source.name)
    command = [sys.executable, str(root / "wrap-web.py"), str(source), "--title", title]
    if args.build_assets:
        command.append("--build-assets")
    if destination != source:
        if destination.exists():
            raise ValueError(f"Destination already exists: {destination}")
        if source in destination.parents:
            raise ValueError("Separate Surface project must be outside the website directory")
        destination.mkdir(parents=True)
        try:
            subprocess.run(command + ["--destination", str(destination / "surface.web.json")], check=True)
        except BaseException:
            if not any(destination.iterdir()):
                destination.rmdir()
            raise
    else:
        subprocess.run(command, check=True)
    print(f"Run: surface run {destination}")


if __name__ == "__main__":
    try:
        main()
    except (ValueError, OSError, EOFError, subprocess.CalledProcessError) as error:
        sys.exit(f"surface: {error}")
