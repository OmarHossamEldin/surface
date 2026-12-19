"""Build pinned public plugins and exercise the actual ABI on each host."""
import ctypes as c
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import time
import traceback

system = {"win32":"windows","darwin":"macos","linux":"linux"}[sys.platform]
root = Path(__file__).resolve().parents[1]
def run(*args):
    subprocess.run(args, check=True)

def probe(path, name):
    lib = c.CDLL(str(path))
    lib.surface_plugin_id.restype = c.c_char_p
    assert lib.surface_plugin_id().decode() == name
    assert lib.surface_plugin_abi_version() == 1
    lib.surface_plugin_call.restype = c.c_void_p
    lib.surface_plugin_free.argtypes = [c.c_void_p]
    def call(op, **args):
        for _ in range(400):
            ptr = lib.surface_plugin_call(op.encode(), json.dumps(args).encode())
            assert ptr
            try:
                result = json.loads(c.string_at(ptr))
            finally:
                lib.surface_plugin_free(ptr)
            assert result["ok"], result
            value = result["value"]
            if op == "poll":
                if value["done"]:
                    return value["value"]
                time.sleep(.01)
            elif isinstance(value,dict) and "request" in value:
                op,args = "poll",{"request":value["request"]}
            else:
                return value
        raise TimeoutError(name)
    if name == "force_update":
        assert call("check",minimum=18) == {"installed":17,"minimum":18,"required":True}
    elif name == "background_tasks":
        assert call("schedule",id=7,delaySeconds=0)
        assert call("schedule",id=8,delaySeconds=120)
        assert call("cancel",id=8)
        assert call("drain") == [7] and call("drain") == []
    elif name == "screenshots":
        assert call("isProtected") is False
    elif name == "shortcuts":
        assert call("ids") == []
    print(name, "ABI passed", flush=True)

def build(folder, slug, target):
    name = slug.replace("-","_")
    src = folder/"native"/system
    if system == "macos":
        run("xcrun","--sdk","iphonesimulator","clang","-fobjc-arc","-fblocks",
            "-target","arm64-apple-ios17.0-simulator","-fsyntax-only",
            "-I",root/"platform/apple/plugins",folder/"native/apple-mobile/Plugin.m")
    if (src/"Cargo.toml").exists():
        for action in ("test","build"):
            run("cargo",action,"--locked","--quiet","--manifest-path",src/"Cargo.toml")
        suffix = {"windows":".dll","linux":".so","macos":".dylib"}[system]
        prefix = "" if system=="windows" else "lib"
        path = target/"debug"/f"{prefix}surface_plugin_{name}{suffix}"
    else:
        path = target/f"libsurface_plugin_{name}.dylib"
        run("bash",src/"build.sh",path)
    run(sys.executable,__file__,path,name)
    if system == "macos" and name in {"camera","location","share","biometrics"}:
        run(target/"worker",path,name)

if len(sys.argv)==3:
    probe(Path(sys.argv[1]),sys.argv[2])
else:
    failed=[]
    with tempfile.TemporaryDirectory() as temp:
        target=Path(temp)/"target"
        target.mkdir()
        if system == "macos":
            run("clang","-fobjc-arc","-fblocks","-framework","Foundation",root/"tests/desktop-worker.m","-o",target/"worker")
        os.environ.update(CARGO_TARGET_DIR=str(target),SURFACE_DATA_DIR=temp,SURFACE_APP_ID="dev.surfacephp.probe")
        for row in (root/"tests/desktop-plugins.lock").read_text().splitlines():
            slug,rev=row.split()
            if system=="linux" and slug=="permissions": continue
            folder=Path(temp)/slug
            print("::group::"+slug,flush=True)
            try:
                run("git","init","-q",folder)
                run("git","-C",folder,"fetch","-q","--depth=1",f"https://github.com/SurfacePHP/{slug}.git",rev)
                run("git","-C",folder,"checkout","-q","--detach",rev)
                build(folder,slug,target)
            except Exception:
                traceback.print_exc()
                failed.append(slug)
            print("::endgroup::",flush=True)
    if failed: sys.exit("Failed: "+", ".join(failed))
