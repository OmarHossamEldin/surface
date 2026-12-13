"""Extract the reusable, application-independent payload of a verified source APK."""
import pathlib
import json
import re
import shutil
import sys
import zipfile

apk_path, destination = map(pathlib.Path, sys.argv[1:3])
# NSH Android ships no resource tree; accept (and ignore) an empty/absent 3rd arg.
resources = pathlib.Path(sys.argv[3]) if len(sys.argv) > 3 and sys.argv[3] else None
manifest = pathlib.Path(sys.argv[4] if len(sys.argv) > 4 else sys.argv[-1])
core = {
    f"lib/{abi}/{library}"
    for abi in ("arm64-v8a", "x86_64")
    for library in ("libnsh.so", "libphp.so")
}
licenses = {
    "assets/SurfacePHP-LICENSE",
    "assets/NSH-LICENSE",
    "assets/PHP-LICENSE",
}
metadata = {"assets/surface-runtime-features"}
# NSH Android ships no separate renderer resource tree; classes.dex carries com.longbridge.nsh.
required = core | {"classes.dex"}

with zipfile.ZipFile(apk_path) as apk:
    names = apk.namelist()
    if ("assets/surface-plugins.json" in names and json.loads(apk.read("assets/surface-plugins.json"))) or any(
        re.fullmatch(r"lib/[^/]+/libsurface_plugin_.*\.so", name) for name in names
    ):
        sys.exit("Android SDK templates must be exported from an APK without selected plugins")
    if len(names) != len(set(names)) or not required <= set(names):
        sys.exit(f"Invalid dual-ABI source APK; missing {required - set(names)} or duplicate entries")
    for name in names:
        if not (
            name in core
            or name in licenses
            or name in metadata
            or re.fullmatch(r"classes(?:[2-9][0-9]*|1[0-9]+)?\.dex", name)
        ):
            continue
        if name.endswith("/"):
            continue
        parts = name.split("/")
        if any(part in {"", ".", ".."} or "\\" in part for part in parts):
            sys.exit(f"Unsafe APK asset path: {name!r}")
        target = destination.joinpath(*parts)
        target.parent.mkdir(parents=True, exist_ok=True)
        with apk.open(name) as source, target.open("xb") as output:
            shutil.copyfileobj(source, output)
    # Only export the interface for templates built with the Java plugin host.
    if ("assets/surface-plugins.json" in names
            and any(b"Ldev/surfacephp/app/SurfacePlugin;" in apk.read(name)
                    for name in names if re.fullmatch(r"classes\d*\.dex", name))):
        shutil.copy2(manifest.with_name("SurfacePlugin.java"), destination / "SurfacePlugin.java")

if resources is not None and resources.is_dir():
    shutil.copytree(resources, destination / "res")
shutil.copy2(manifest, destination / "AndroidManifest.xml")
