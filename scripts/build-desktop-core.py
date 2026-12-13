"""Build the toolchain-free minimal app runner alongside the full development SDK."""
import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys


root = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser()
parser.add_argument("output", type=Path)
parser.add_argument("--profile", default="release")
parser.add_argument("--target")
parser.add_argument("--without-webview", action="store_true", help="Linux native-only runner")
args = parser.parse_args()
windows = sys.platform == "win32"
macos = sys.platform == "darwin"
binary = "surface-app" if windows else "surface"
target = Path(os.environ.get("CARGO_TARGET_DIR", "target"))
command = ["cargo", "rustc" if macos else "build", "--locked", "--no-default-features",
           "--profile", args.profile, "--bin", binary]
if args.target:
    target /= args.target
    command.extend(["--target", args.target])
if macos:
    command.extend(["--", "-C", "link-arg=-Wl,-rpath,@executable_path/../Frameworks"])
prepare = [sys.executable, "scripts/prepare-nsh.py", "--features", ""]
if sys.platform == "linux":
    prepare.append("--linux")
    if not args.without_webview:
        command.extend(["--features", "linux-webview"])
elif args.without_webview:
    parser.error("--without-webview requires Linux")
paths = json.loads(subprocess.check_output(prepare, cwd=root))
command[1:1] = ["--config", "paths=" + json.dumps(paths, ensure_ascii=False)]
subprocess.run(command, cwd=root, env={**os.environ, "CARGO_BUILD_JOBS": "1"}, check=True)
profile = "debug" if args.profile == "dev" else args.profile
shutil.copy2(root / target / profile / (binary + (".exe" if windows else "")), args.output)
