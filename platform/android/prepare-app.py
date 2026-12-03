"""Stage an Android application and its SDK without requiring Composer."""
import os
import pathlib
import re
import shutil
import sys
import xml.etree.ElementTree as ET

root, stage = map(pathlib.Path, sys.argv[1:3])
project = pathlib.Path(sys.argv[3]) if sys.argv[3] else None
app = stage / "assets/surface-app"
app_id = os.environ.get("SURFACE_ANDROID_APP_ID", "dev.surfacephp.app")
label = os.environ.get("SURFACE_ANDROID_LABEL", "SurfacePHP")
if not re.fullmatch(r"[a-zA-Z][a-zA-Z0-9_]*(?:\.[a-zA-Z][a-zA-Z0-9_]*)+", app_id):
    sys.exit(f"Invalid Android application ID: {app_id}")
if not label.strip():
    sys.exit("Android application label must not be empty")

android = "http://schemas.android.com/apk/res/android"
ET.register_namespace("android", android)
manifest_path = pathlib.Path(sys.argv[4]) if len(sys.argv) > 4 else root / "platform/android/AndroidManifest.xml"
manifest = ET.parse(manifest_path)
manifest.getroot().set("package", app_id)
manifest.find("application").set(f"{{{android}}}label", label)
manifest.write(stage / "AndroidManifest.xml", encoding="utf-8", xml_declaration=True)

shutil.copytree(root / "src", app / "src")
shutil.copy2(root / "autoload.php", app / "autoload.php")
(app / "vendor").mkdir()
(app / "vendor/autoload.php").write_text("<?php\nrequire_once dirname(__DIR__).'/autoload.php';\n")
if project:
    def copy_project(source, destination):
        destination.mkdir()
        for path in source.iterdir():
            if path.name in {".git", ".env"} or path.name.startswith(".env."):
                continue
            # Local Composer path mirrors can contain nested Rust build outputs.
            if path.name == "target":
                continue
            if path.parent == project and path.name in {"dist", "build", ".surface"}:
                continue
            if path.is_symlink():
                sys.exit(f"Android packaging does not support symlinks: {path}")
            if path.is_dir():
                copy_project(path, destination / path.name)
            elif path.is_file():
                shutil.copy2(path, destination / path.name)
            else:
                sys.exit(f"Unsupported project file: {path}")

    copy_project(project, app / "app/project")
    entry = "project/app.php"
else:
    shutil.copy2(os.environ.get("SURFACE_ANDROID_APP", root / "examples/counter.php"), app / "app/counter.php")
    entry = "counter.php"

(app / "app/main.php").write_text(f"""<?php
declare(strict_types=1);

putenv('SURFACE_AUTOLOAD='.dirname(__DIR__).'/autoload.php');
$entry = __DIR__.'/{entry}';
chdir(dirname($entry));
require $entry;
""")
