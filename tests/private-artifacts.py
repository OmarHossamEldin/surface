"""Compare actual private SDK and Android Go artifacts with the pinned checkout."""
import json
from pathlib import Path
import subprocess
import sys
from zipfile import ZipFile

root = Path(__file__).resolve().parents[1]


def revision(path):
    return subprocess.check_output(["git", "rev-parse", f"HEAD:{path}"], cwd=root, text=True).strip()


with ZipFile(sys.argv[1]) as sdk, ZipFile(sys.argv[2]) as go:
    base = "assets/surface-app/"
    project = base + "app/project/"
    vendor = project + "vendor/"
    assert go.read("assets/surface-runtime-features").strip() == b"full"
    prefix = "Surface.app/Contents/Resources/" if "Surface.app/Contents/Resources/sdk/src/PreviewPlugins.php" in sdk.namelist() else ""
    def php_source(archive, name):
        return archive.read(name).replace(b"\r\n", b"\n")

    assert php_source(go, base + "src/PreviewPlugins.php") == php_source(sdk, prefix + "sdk/src/PreviewPlugins.php")
    app = subprocess.check_output(["git", "show", revision("apps/surface-go") + ":app.php"],
                                  cwd=root / "apps/surface-go")
    assert go.read(project + "app.php") == app
    installed = json.loads(go.read(vendor + "composer/installed.json"))["packages"]
    versions = {p["name"]: p["version"] for p in installed if p["name"].startswith("surfacephp/")}
    manifests = [p for p in sdk.namelist() if p.startswith("packages/") and p.endswith("/composer.json")
                 and p.count("/") == 2]
    assert len(manifests) == len(versions) == 33
    registry = {}
    for manifest in manifests:
        package = json.loads(sdk.read(manifest))
        slug = manifest.split("/")[1]
        name = "surfacephp/" + slug
        assert package["name"] == name and versions[name] == package["version"], name
        extra = package["extra"]["surfacephp"]
        assert extra["revision"] == revision("plugins/" + slug), name
        if "plugin" in extra:
            registry[extra["plugin"]] = extra["android"]["class"] if "android" in extra else None
        source = f"packages/{slug}/src/"
        target = vendor + name + "/src/"
        php = {p[len(source):]: php_source(sdk, p) for p in sdk.namelist() if p.startswith(source) and p.endswith(".php")}
        actual = {p[len(target):]: php_source(go, p) for p in go.namelist() if p.startswith(target) and p.endswith(".php")}
        assert php and php == actual, name
    assert len(registry) == 23
    expected = {key: value for key, value in registry.items() if value}
    assert expected == json.loads(go.read("assets/surface-plugins.json"))
    print("SDK/Go: pinned app, preview dispatcher, 33 PHP packages and Android registry match")
