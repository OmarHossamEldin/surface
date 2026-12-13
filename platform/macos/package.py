"""Package a native PHP project into the relocatable macOS application template."""
import os
import platform
from pathlib import Path
import plistlib
import re
import runpy
import shutil
import subprocess
import sys
import tempfile


def package(template, project, output):
    project = Path(project).resolve(strict=True)
    output = Path(output).absolute()
    if not (project / "app.php").is_file() or (project / "surface.web.json").exists():
        raise ValueError("Expected a native project containing app.php")
    if output.suffix != ".app" or output.exists() or output.is_symlink():
        raise ValueError("Output must be a new .app path")
    identifier = os.environ.get("SURFACE_MACOS_APP_ID", "dev.surfacephp.app")
    if not re.fullmatch(r"[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+", identifier):
        raise ValueError("Invalid SURFACE_MACOS_APP_ID")
    label = os.environ.get("SURFACE_MACOS_LABEL", output.stem)
    output.parent.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(dir=output.parent) as temporary:
        build = Path(temporary) / output.name
        shutil.copytree(template, build)
        sdk = Path(__file__).resolve().parent
        core = sdk / "surface-core.bin"
        minimal = (os.environ.get("SURFACE_FULL_RUNTIME") != "1" and core.is_file()
                   and not runpy.run_path(str(sdk / "native-features.py"))["resolve"](project))
        if minimal:
            shutil.copy2(core, build / "Contents/MacOS/surface.bin")
        plugin_dir = build / "Contents/Frameworks/plugins"
        subprocess.run([sys.executable, str(sdk / "stage-plugins.py"), str(project),
                        f"macos/{platform.machine()}", str(plugin_dir), str(sdk / "plugins")],
                       check=True)
        for library in plugin_dir.glob("*.dylib"):
            subprocess.run(["codesign", "--force", "--sign", "-", str(library)], check=True)
        destination = build / "Contents/Resources/app"
        shutil.rmtree(destination)
        destination.mkdir()
        for current, directories, files in os.walk(project):
            current = Path(current)
            relative = current.relative_to(project)
            directories[:] = [
                name for name in directories
                if name != ".git" and (current / name) != Path(temporary)
                and not name.endswith(".app")
                and not (relative == Path(".") and name in {"dist", "build", "target", ".surface"})
            ]
            for name in directories + files:
                source = current / name
                if source.is_symlink():
                    raise ValueError(f"Symlink not supported: {source}")
            for name in files:
                if name == ".env" or name.startswith(".env.") or name == ".git":
                    continue
                source = current / name
                if not source.is_file():
                    raise ValueError(f"Unsupported project file: {source}")
                target = destination / relative / name
                target.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(source, target)
        plist = build / "Contents/Info.plist"
        info = plistlib.loads(plist.read_bytes())
        if minimal:
            for key in ("NSMicrophoneUsageDescription", "NSSpeechRecognitionUsageDescription"):
                info.pop(key, None)
            if not (plugin_dir / "libsurface_plugin_location.dylib").is_file():
                for key in ("NSLocationUsageDescription", "NSLocationWhenInUseUsageDescription"):
                    info.pop(key, None)
        info.update(CFBundleIdentifier=identifier, CFBundleName=label, CFBundleDisplayName=label)
        plist.write_bytes(plistlib.dumps(info))
        subprocess.run(["codesign", "--force", "--sign", "-", str(build)], check=True)
        subprocess.run(["codesign", "--verify", "--deep", "--strict", str(build)], check=True)
        build.rename(output)
    print(output)


if __name__ == "__main__":
    try:
        package(*sys.argv[1:])
    except (OSError, ValueError, subprocess.CalledProcessError) as error:
        sys.exit(f"surface: {error}")
