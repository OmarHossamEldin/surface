"""Stage the PHP SDK and its locked production Composer dependencies."""

import argparse
from pathlib import Path
import shutil
import subprocess


def stage(source, destination, prebuilt=False):
    destination.mkdir(parents=True, exist_ok=True)
    shutil.copytree(source / "src", destination / "src", dirs_exist_ok=True)
    for name in ("Container.php", "ContainerException.php", "ContainerNotFoundException.php"):
        (destination / "src" / name).unlink(missing_ok=True)
    shutil.copy2(source / "autoload.php", destination / "autoload.php")
    if prebuilt:
        if not (source / "vendor/composer/autoload_real.php").is_file():
            raise RuntimeError("Prebuilt SDK is missing its Composer runtime dependencies")
        shutil.copytree(source / "vendor", destination / "vendor", dirs_exist_ok=True)
        return

    for name in ("composer.json", "composer.lock"):
        shutil.copy2(source / name, destination / name)
    composer = shutil.which("composer")
    if composer is None:
        raise RuntimeError("Building the SDK from source requires Composer")
    subprocess.run(
        [composer, "install", "--no-dev", "--no-interaction", "--no-progress",
         "--prefer-dist", "--no-scripts", "--no-plugins"],
        cwd=destination, check=True,
    )


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("source", type=Path)
    parser.add_argument("destination", type=Path)
    parser.add_argument("--prebuilt", action="store_true")
    args = parser.parse_args()
    stage(args.source.resolve(), args.destination.resolve(), args.prebuilt)
