"""Reject strong PHP dynamic imports unavailable in the target Android SDK."""
import os
import pathlib
import re
import subprocess
import sys

ndk = pathlib.Path(os.environ["ANDROID_NDK_HOME"])
toolchain = ndk / "toolchains/llvm/prebuilt/linux-x86_64"
nm = toolchain / "bin/llvm-nm"
readelf = toolchain / "bin/llvm-readelf"
targets = {"arm64-v8a": "aarch64-linux-android", "x86_64": "x86_64-linux-android"}
abi, library = sys.argv[1:]
stubs = toolchain / "sysroot/usr/lib" / targets[abi] / "33"


def output(*args):
    return subprocess.check_output(args, text=True)


dynamic = output(readelf, "-d", library)
needed = set(re.findall(r"\(NEEDED\).*\[(.*?)\]", dynamic))
definitions = set()
for name in needed:
    stub = stubs / name
    if not stub.is_file():
        raise SystemExit(f"Unexpected PHP dependency: {name}")
    for line in output(nm, "-D", "--defined-only", stub).splitlines():
        symbol = line.split()[-1]
        definitions.add(symbol.replace("@@", "@"))
        if "@@" in symbol:
            definitions.add(symbol.split("@@")[0])
imports = {
    line.split()[-1]
    for line in output(nm, "-D", "--undefined-only", library).splitlines()
    if line.split()[0] == "U"
}
missing = imports - definitions
if missing:
    raise SystemExit(f"{abi}: unresolved strong symbols: {', '.join(sorted(missing))}")
print(f"{abi}: all {len(imports)} strong PHP imports resolve against Android API 33 stubs")
