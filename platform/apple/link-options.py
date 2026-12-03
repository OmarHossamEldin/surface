"""Translate PHP's static link libraries into Cargo rustc-link-lib values."""
import shlex
import subprocess
import sys

config = sys.argv[1]
ldflags = subprocess.check_output([config, "--ldflags"], text=True).strip()
if ldflags:
    sys.exit(f"Unsupported PHP linker flags for the minimal Apple build: {ldflags}")
flags = iter(shlex.split(subprocess.check_output([config, "--libs"], text=True)))
libraries = []
for flag in flags:
    if flag.startswith("-l") and len(flag) > 2:
        libraries.append(flag[2:])
    elif flag == "-framework":
        libraries.append("framework=" + next(flags))
    else:
        sys.exit(f"Unsupported PHP library flag: {flag}")
print(" ".join(libraries))
