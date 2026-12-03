"""Extract the reusable, application-independent payload of a verified source APK."""
import pathlib
import re
import shutil
import sys
import zipfile

apk_path, destination, resources, manifest = map(pathlib.Path, sys.argv[1:])
core = {
    f"lib/{abi}/{library}"
    for abi in ("arm64-v8a", "x86_64")
    for library in ("libmakepad.so", "libphp.so")
}
licenses = {
    "assets/SurfacePHP-LICENSE",
    "assets/Makepad-LICENSE",
    "assets/PHP-LICENSE",
}
required = core | {"classes.dex", "assets/makepad/makepad_widgets/resources/IBMPlexSans-Text.ttf"}

with zipfile.ZipFile(apk_path) as apk:
    names = apk.namelist()
    if len(names) != len(set(names)) or not required <= set(names):
        sys.exit(f"Invalid dual-ABI source APK; missing {required - set(names)} or duplicate entries")
    for name in names:
        if not (
            name in core
            or name in licenses
            or name.startswith("assets/makepad/")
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

shutil.copytree(resources, destination / "res")
shutil.copy2(manifest, destination / "AndroidManifest.xml")
