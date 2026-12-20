# Surface Go

Install the Surface Go Android preview client, then start a native PHP
project on your computer:

```sh
adb reverse tcp:8765 tcp:8765
surface go .
```

Scan the pairing QR code or enter `http://127.0.0.1:8765` and the printed
pairing token on the phone.
For a trusted local Wi-Fi network, use `surface go . --host <LAN-IP>`
and enter that address instead. The phone renders native NSH snapshots
and sends UI events back to the persistent PHP worker on the computer.
Source changes reload the PHP worker and preserve compatible Signal values
without rebuilding or reinstalling the preview APK.

Surface Go includes recent projects, theme settings and 23 Android
plugins, including `surfacephp/qr-scanner`, and 10 NSH feature packages.
Install any PHP APIs you use in the project on the development computer.
PHP workers execute on the development
computer, while the phone renders the UI and performs supported native
plugin operations. Plugins with additional native code require a new
client build. Local project assets are not yet transported to the client.
Connections are token-authenticated but unencrypted; use USB or a trusted
local network.

### Faster CI builds

Use **Android native verification** with `surface_go` or **Apple native SDK smoke**
with `ios_only`. Run again on the same branch after updating the Go submodule.
The first build compiles the runtime and plugins. Later builds reuse the packages
when only tracked PHP files inside `apps/surface-go` change. The workflows
replace the launcher, sign again with a temporary development identity and run
the emulator or simulator checks. Production signing stays separate.

Changes to the SDK, plugin revisions, Go dependencies, assets, build scripts or
toolchain invalidate the cache. To force a full build, remove the matching
`go-v1-` entry under **Actions → Caches**. Cache availability depends on branch
scope and GitHub eviction. The APK retry and simulator pairing inputs reuse a
specific previous artifact unchanged; leave them blank to build a new launcher.

### Compatibility in development builds

The preview server chooses a shared protocol from `Surface-Preview-Protocol`
and returns `Surface-SDK-Version`. Clients advertise optional renderer
features with `Surface-Preview-Features`. Protocol 1 clients without that
header can still preview apps that do not request the new APIs.
If a snapshot needs unavailable screen, window, accessibility or navigation
features, the preview names the missing API and asks for a client update.
The server retains undelivered startup calls until a compatible client
connects or the source changes. Returning Home resets window overrides
requested by the preview, including brightness and privacy shielding.
This check also runs after edits. An HTTP 426 means there is no shared
protocol version. Run `surface update`, update Surface Go, then pair again.

The desktop terminal identifies failing plugin operations and window
commands without logging their arguments. A supported API may still
be unavailable on a specific device or OS.

### iOS development build

From a source checkout with the Go and plugin submodules, on macOS with
Xcode and the simulator PHP runtime built:

```sh
bash apps/surface-go/build-ios.sh aarch64-apple-ios-sim
```

The iOS-only Apple workflow also stages `SurfaceGo.app.zip` for simulator
testing. Use manual pairing on a simulator without a camera. On a device,
use the development machine's LAN address. The build includes the PHP
packages and requires all 23 static mobile plugin backends. See the
[iOS operation limits](../../platform/apple/plugins/README.md) before
testing hardware features. Signing a device build requires an
Apple identity and matching provisioning profile.

See [Surface Go](https://github.com/SurfacePHP/go) for build instructions.
