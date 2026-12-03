#!/usr/bin/env python3
"""Inspect an existing PHP web project without installing dependencies."""
import argparse
import json
from pathlib import Path
import subprocess
import sys


def require(condition, message):
    if not condition:
        raise ValueError(message)


def read_json(path):
    return json.loads(path.read_text(encoding="utf-8")) if path.is_file() else {}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("project", type=Path)
    parser.add_argument("--build-assets", action="store_true")
    parser.add_argument("--destination", type=Path)
    parser.add_argument("--title")
    args = parser.parse_args()
    project = args.project
    public = "public" if (project / "public/index.php").is_file() else "."
    require((project / public / "index.php").is_file(),
            "Expected public/index.php or index.php")
    composer = read_json(project / "composer.json")
    requirements = composer.get("require", {})
    framework = ("laravel" if "laravel/framework" in requirements or (project / "artisan").is_file()
                 else "symfony" if "symfony/framework-bundle" in requirements or
                 (project / "bin/console").is_file() else "php")
    if (project / "composer.json").is_file():
        require((project / "vendor/autoload.php").is_file(),
                "Composer dependencies are missing; run composer install in the project first")
        lock = read_json(project / "composer.lock")
        installed = read_json(project / "vendor/composer/installed.json")
        if lock:
            packages = installed if isinstance(installed, list) else installed.get("packages", [])
            versions = {p["name"]: p.get("version") for p in packages}
            missing = [p["name"] for p in lock.get("packages", [])
                       if versions.get(p["name"]) != p.get("version")]
            require(not missing, "Composer dependencies are missing or outdated: "
                    + ", ".join(missing) + "; run composer install")

    package = read_json(project / "package.json")
    has_build = "build" in package.get("scripts", {})
    if args.build_assets:
        require(has_build, "No npm build script found in package.json")
        require((project / "node_modules").is_dir(),
                "node_modules is missing; install the project's npm dependencies first")
        subprocess.run(["npm", "run", "build"], cwd=project, check=True)
    if has_build:
        assets = project / public
        if any(project.glob("vite.config.*")):
            candidates = [assets / "build/manifest.json", assets / "build/.vite/manifest.json",
                          project / "dist/index.html", assets / "dist/index.html"]
        elif (project / "webpack.config.js").is_file():
            candidates = [assets / "build/entrypoints.json", assets / "build/manifest.json",
                          assets / "build/index.js"]
        else:
            candidates = [assets / "build", assets / "dist", assets / "assets", project / "dist"]
        require(any(p.is_file() or (p.is_dir() and any(p.iterdir())) for p in candidates),
                "No existing asset build found; run npm run build or use --build-assets")

    config = {"mode": "web", "public": public, "entry": "index.php",
              "title": project.name, "framework": framework}
    destination = args.destination or project / "surface.web.json"
    if args.destination:
        config["source"] = str(project.resolve())
    if args.title:
        config["title"] = args.title
    if destination.exists():
        existing = read_json(destination)
        require(all(existing.get(key) == config[key] for key in ("mode", "public", "entry")),
                "surface.web.json already exists with a different entry; edit it directly")
    else:
        destination.write_text(json.dumps(config, indent=2) + "\n", encoding="utf-8")
    print(f"Prepared {destination}")


if __name__ == "__main__":
    try:
        main()
    except (ValueError, OSError, subprocess.CalledProcessError) as error:
        sys.exit(f"surface: {error}")
