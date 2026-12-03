"""Verify the native dependency closure and PHP/Makepad assets of an APK."""
import os
import pathlib
import re
import subprocess
import sys
import tempfile
import zipfile

ndk = pathlib.Path(os.environ["ANDROID_NDK_HOME"])
toolchain = ndk / "toolchains/llvm/prebuilt/linux-x86_64"
readelf = toolchain / "bin/llvm-readelf"
targets = {"arm64-v8a": "aarch64-linux-android", "x86_64": "x86_64-linux-android"}
required = {
    "AndroidManifest.xml", "classes.dex",
    "assets/surface-app/app/main.php",
    "assets/surface-app/autoload.php",
    "assets/surface-app/src/App.php",
    "assets/surface-app/vendor/autoload.php",
    "assets/makepad/makepad_widgets/resources/IBMPlexSans-Text.ttf",
}

with zipfile.ZipFile(sys.argv[1]) as apk, tempfile.TemporaryDirectory() as directory:
    assert apk.testzip() is None, "Corrupt APK"
    names = set(apk.namelist())
    assert required <= names, f"Missing APK files: {required - names}"
    if len(sys.argv) > 2:
        # AAPT's default asset ignore rules can silently drop project files.
        # Confirm the complete staged application survived APK assembly.
        stage = pathlib.Path(sys.argv[2])
        for path in (stage / "assets/surface-app").rglob("*"):
            if path.is_file():
                name = path.relative_to(stage).as_posix()
                assert name in names, f"Missing staged application file: {name}"
                assert apk.read(name) == path.read_bytes(), f"Changed application file: {name}"
        staged_libraries = {path.relative_to(stage).as_posix()
                            for path in (stage / "lib").rglob("*.so")}
        apk_libraries = {name for name in names if name.startswith("lib/") and name.endswith(".so")}
        assert apk_libraries == staged_libraries, (
            f"Unexpected APK native libraries: {apk_libraries - staged_libraries}; "
            f"missing: {staged_libraries - apk_libraries}"
        )
    abis = {name.split("/")[1] for name in names if name.startswith("lib/") and name.endswith(".so")}
    assert abis and abis <= targets.keys(), f"Unexpected ABIs: {abis}"
    for abi in sorted(abis):
        libraries = {pathlib.PurePosixPath(name).name: name for name in names
                     if name.startswith(f"lib/{abi}/") and name.endswith(".so")}
        assert {"libmakepad.so", "libphp.so"} <= libraries.keys()
        stubs = toolchain / "sysroot/usr/lib" / targets[abi] / "33"
        for library, entry in sorted(libraries.items()):
            path = pathlib.Path(directory) / library
            path.write_bytes(apk.read(entry))
            info = subprocess.check_output([readelf, "-h", "-d", "--dyn-syms", "--wide", path], text=True)
            machine = "AArch64" if abi == "arm64-v8a" else "Advanced Micro Devices X86-64"
            assert machine in info, f"Wrong ELF architecture for {entry}"
            needed = set(re.findall(r"\(NEEDED\).*\[(.*?)\]", info))
            missing = {name for name in needed if name not in libraries and not (stubs / name).is_file()}
            assert not missing, f"{entry} missing native dependencies: {missing}"
            if library == "libmakepad.so":
                assert "libphp.so" in needed
                assert "Java_dev_makepad_android_MakepadNative_activityOnCreate" in info
                assert "JNI_OnLoad" in info
            elif library == "libphp.so":
                assert re.search(r"\(SONAME\).*\[libphp\.so\]", info)
                subprocess.run(
                    [sys.executable, pathlib.Path(__file__).with_name("verify-php-symbols.py"), abi, path],
                    check=True,
                )
            print(f"{entry}: DT_NEEDED {', '.join(sorted(needed))}")
    print(f"APK payload verified: {len(names)} entries; ABIs {', '.join(sorted(abis))}")
